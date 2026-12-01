<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BarcodeScanned implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>|null  $variant
     */
    public function __construct(
        public readonly string $targetDeviceId,
        public readonly string $scannerDeviceId,
        public readonly string $scannerDeviceCode,
        public readonly string $barcode,
        public readonly int $quantity,
        public readonly string $scannedAt,
        public readonly ?array $variant = null,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("pos.register.{$this->targetDeviceId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'barcode.scanned';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'target_device_id' => $this->targetDeviceId,
            'scanner_device_id' => $this->scannerDeviceId,
            'scanner_device_code' => $this->scannerDeviceCode,
            'barcode' => $this->barcode,
            'quantity' => $this->quantity,
            'scanned_at' => $this->scannedAt,
            'variant' => $this->variant,
        ];
    }
}
