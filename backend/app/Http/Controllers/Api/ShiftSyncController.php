<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\ShiftStatus;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Shift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ShiftSyncController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shifts' => ['required', 'array', 'min:1', 'max:100'],
            'shifts.*.id' => ['required', 'uuid'],
            'shifts.*.device_id' => ['required', 'uuid', 'exists:devices,id'],
            'shifts.*.opened_by_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'shifts.*.closed_by_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'shifts.*.status' => ['required', Rule::enum(ShiftStatus::class)],
            'shifts.*.opening_float_cents' => ['required', 'integer', 'min:0'],
            'shifts.*.counted_cash_cents' => ['nullable', 'integer', 'min:0'],
            'shifts.*.opened_at' => ['required', 'date'],
            'shifts.*.closed_at' => ['nullable', 'date'],
            'shifts.*.notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $authUserId = $request->user()->id;
        $results = [];
        $syncedDeviceIds = [];

        foreach ($validated['shifts'] as $shiftData) {
            $result = DB::transaction(function () use ($shiftData, $authUserId): array {
                $existing = Shift::query()->find($shiftData['id']);
                $incomingStatus = ShiftStatus::from($shiftData['status']);

                if ($existing !== null) {
                    // Already closed: idempotent no-op, never mutate closed EOD counts
                    if ($existing->status === ShiftStatus::Closed) {
                        return [
                            'id' => $existing->id,
                            'status' => 'duplicate',
                            'shift' => $this->formatShift($existing),
                        ];
                    }

                    // Open -> Open: idempotent no-op
                    if ($incomingStatus === ShiftStatus::Open) {
                        return [
                            'id' => $existing->id,
                            'status' => 'duplicate',
                            'shift' => $this->formatShift($existing),
                        ];
                    }

                    // Open -> Closed transition
                    $expectedCash = $this->calculateExpectedCashCents($existing);
                    $countedCash = isset($shiftData['counted_cash_cents'])
                        ? (int) $shiftData['counted_cash_cents']
                        : null;
                    $variance = $countedCash !== null ? $countedCash - $expectedCash : null;

                    $existing->forceFill([
                        'closed_by_user_id' => $shiftData['closed_by_user_id'] ?? $authUserId,
                        'status' => ShiftStatus::Closed,
                        'expected_cash_cents' => $expectedCash,
                        'counted_cash_cents' => $countedCash,
                        'variance_cents' => $variance,
                        'closed_at' => $shiftData['closed_at'] ?? now(),
                        'notes' => $shiftData['notes'] ?? $existing->notes,
                    ])->save();

                    return [
                        'id' => $existing->id,
                        'status' => 'updated',
                        'shift' => $this->formatShift($existing->fresh()),
                    ];
                }

                // New shift (created offline as open or already closed)
                $openingFloat = (int) $shiftData['opening_float_cents'];
                $expectedCash = null;
                $countedCash = isset($shiftData['counted_cash_cents'])
                    ? (int) $shiftData['counted_cash_cents']
                    : null;
                $variance = null;

                if ($incomingStatus === ShiftStatus::Closed) {
                    $expectedCash = $this->calculateExpectedCashCentsForShiftId($shiftData['id'], $openingFloat);
                    $variance = $countedCash !== null ? $countedCash - $expectedCash : null;
                }

                $shift = Shift::query()->create([
                    'id' => $shiftData['id'],
                    'device_id' => $shiftData['device_id'],
                    'opened_by_user_id' => $shiftData['opened_by_user_id'] ?? $authUserId,
                    'closed_by_user_id' => $incomingStatus === ShiftStatus::Closed
                        ? ($shiftData['closed_by_user_id'] ?? $authUserId)
                        : null,
                    'status' => $incomingStatus,
                    'opening_float_cents' => $openingFloat,
                    'expected_cash_cents' => $expectedCash,
                    'counted_cash_cents' => $countedCash,
                    'variance_cents' => $variance,
                    'opened_at' => $shiftData['opened_at'],
                    'closed_at' => $incomingStatus === ShiftStatus::Closed
                        ? ($shiftData['closed_at'] ?? now())
                        : null,
                    'notes' => $shiftData['notes'] ?? null,
                ]);

                return [
                    'id' => $shift->id,
                    'status' => 'created',
                    'shift' => $this->formatShift($shift),
                ];
            });

            $syncedDeviceIds[$shiftData['device_id']] = true;
            $results[] = $result;
        }

        if ($syncedDeviceIds !== []) {
            Device::query()
                ->whereIn('id', array_keys($syncedDeviceIds))
                ->update([
                    'last_seen_at' => now(),
                    'last_synced_at' => now(),
                ]);
        }

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'results' => $results,
        ]);
    }

    private function calculateExpectedCashCents(Shift $shift): int
    {
        return $this->calculateExpectedCashCentsForShiftId($shift->id, (int) $shift->opening_float_cents);
    }

    private function calculateExpectedCashCentsForShiftId(string $shiftId, int $openingFloatCents): int
    {
        $cashSalesCents = (int) Payment::query()
            ->where('method', PaymentMethod::Cash)
            ->whereHas('sale', fn ($q) => $q
                ->where('shift_id', $shiftId)
                ->where('status', SaleStatus::Completed))
            ->sum('amount_cents');

        return $openingFloatCents + $cashSalesCents;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatShift(Shift $shift): array
    {
        return [
            'id' => $shift->id,
            'device_id' => $shift->device_id,
            'opened_by_user_id' => $shift->opened_by_user_id,
            'closed_by_user_id' => $shift->closed_by_user_id,
            'status' => $shift->status->value,
            'opening_float_cents' => (int) $shift->opening_float_cents,
            'expected_cash_cents' => $shift->expected_cash_cents !== null ? (int) $shift->expected_cash_cents : null,
            'counted_cash_cents' => $shift->counted_cash_cents !== null ? (int) $shift->counted_cash_cents : null,
            'variance_cents' => $shift->variance_cents !== null ? (int) $shift->variance_cents : null,
            'opened_at' => $shift->opened_at?->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'notes' => $shift->notes,
        ];
    }
}
