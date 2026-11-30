<?php

namespace App\Enums;

enum StockMovementReason: string
{
    case Sale = 'sale';
    case Void = 'void';
    case RefundRestock = 'refund_restock';
    case Restock = 'restock';
    case Adjustment = 'adjustment';
    case Stocktake = 'stocktake';
    case Damaged = 'damaged';
    case Lost = 'lost';
}
