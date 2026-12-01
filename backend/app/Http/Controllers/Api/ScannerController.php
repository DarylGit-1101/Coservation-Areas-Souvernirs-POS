<?php

namespace App\Http\Controllers\Api;

use App\Events\BarcodeScanned;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScannerController extends Controller
{
    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'barcode' => ['required', 'string', 'max:128'],
            'scanner_device_id' => ['required', 'uuid', 'exists:devices,id'],
            'target_device_id' => ['nullable', 'uuid', 'exists:devices,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);

        $scanner = Device::query()
            ->where('id', $validated['scanner_device_id'])
            ->where('is_active', true)
            ->first();

        if (! $scanner) {
            return response()->json(['message' => 'Scanner device is inactive.'], 422);
        }

        $targetDeviceId = $validated['target_device_id'] ?? $scanner->paired_device_id;
        if (! $targetDeviceId) {
            return response()->json(['message' => 'Scanner is not paired to a register device.'], 422);
        }

        $targetDevice = Device::query()
            ->where('id', $targetDeviceId)
            ->where('is_active', true)
            ->first();

        if (! $targetDevice) {
            return response()->json(['message' => 'Target register device is inactive.'], 422);
        }

        $barcode = trim($validated['barcode']);
        $quantity = (int) ($validated['quantity'] ?? 1);

        $variantModel = ProductVariant::query()
            ->with('product')
            ->where('is_active', true)
            ->where(function ($query) use ($barcode): void {
                $query->where('barcode', $barcode)
                    ->orWhere('sku', $barcode);
            })
            ->first();

        $variantPayload = $variantModel ? [
            'id' => $variantModel->id,
            'product_id' => $variantModel->product_id,
            'product_name' => $variantModel->product?->name,
            'variant_name' => $variantModel->name,
            'sku' => $variantModel->sku,
            'barcode' => $variantModel->barcode,
            'price_cents' => (int) $variantModel->price_cents,
        ] : null;

        $scannedAt = now()->toIso8601String();
        $scanner->forceFill(['last_seen_at' => now()])->save();

        broadcast(new BarcodeScanned(
            targetDeviceId: $targetDevice->id,
            scannerDeviceId: $scanner->id,
            scannerDeviceCode: $scanner->code,
            barcode: $barcode,
            quantity: $quantity,
            scannedAt: $scannedAt,
            variant: $variantPayload,
        ));

        return response()->json([
            'broadcasted' => true,
            'target_device_id' => $targetDevice->id,
            'barcode' => $barcode,
            'quantity' => $quantity,
            'matched' => $variantPayload !== null,
            'variant' => $variantPayload,
            'scanned_at' => $scannedAt,
        ]);
    }
}
