<?php

namespace Tests\Feature;

use App\Enums\DeviceType;
use App\Events\BarcodeScanned;
use App\Models\Device;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ScannerApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_paired_scanner_broadcasts_barcode_to_register_channel(): void
    {
        Event::fake([BarcodeScanned::class]);

        $cashier = User::query()->where('email', 'cashier@conservation-pos.local')->firstOrFail();
        $register = Device::query()->where('code', 'REG1')->firstOrFail();
        $scanner = Device::query()->create([
            'code' => 'SCAN1',
            'name' => 'Counter Phone Scanner',
            'type' => DeviceType::MobileScanner,
            'paired_device_id' => $register->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/scanner/scan', [
                'barcode' => '9550000000021',
                'scanner_device_id' => $scanner->id,
                'quantity' => 2,
            ]);

        $response->assertOk()
            ->assertJsonPath('broadcasted', true)
            ->assertJsonPath('target_device_id', $register->id)
            ->assertJsonPath('matched', true)
            ->assertJsonPath('variant.sku', 'MAG-HB-01')
            ->assertJsonPath('variant.price_cents', 1200);

        Event::assertDispatched(BarcodeScanned::class, function (BarcodeScanned $event) use ($register, $scanner): bool {
            return $event->targetDeviceId === $register->id
                && $event->scannerDeviceId === $scanner->id
                && $event->barcode === '9550000000021'
                && $event->quantity === 2;
        });
    }

    public function test_unpaired_scanner_without_target_is_rejected(): void
    {
        $cashier = User::query()->where('email', 'cashier@conservation-pos.local')->firstOrFail();
        $scanner = Device::query()->create([
            'code' => 'SCAN2',
            'name' => 'Unpaired Phone',
            'type' => DeviceType::MobileScanner,
            'is_active' => true,
        ]);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/scanner/scan', [
                'barcode' => '9550000000021',
                'scanner_device_id' => $scanner->id,
            ])
            ->assertUnprocessable();
    }
}
