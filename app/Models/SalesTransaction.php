<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesTransaction extends Model
{
    /** Metode pembayaran untuk Order offline yang dibayar langsung di kasir. */
    public const PAYMENT_METHODS = ['Tunai', 'QRIS', 'Kartu debit'];

    /** Metode pembayaran untuk Order pihak ketiga (GoFood, GrabFood, ShopeeFood). */
    public const PLATFORM_METHOD = 'Platform online';

    /** Metode pembayaran yang sah untuk sebuah Order, bergantung pada jenis Order. */
    public static function methodsFor(?Order $order): array
    {
        return $order?->type === 'third_party' ? [self::PLATFORM_METHOD] : self::PAYMENT_METHODS;
    }

    protected $fillable = ['order_id', 'payment_method', 'amount', 'transaction_date', 'user_id'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'transaction_date' => 'date',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return 'Order #' . ($this->order?->order_number ?? $this->order_id);
    }

    /** Metode pembayaran beserta nama platform, contoh "Platform online (GoFood)". */
    public function methodLabel(): string
    {
        return $this->payment_method === self::PLATFORM_METHOD && $this->order?->platform
            ? $this->payment_method . ' (' . $this->order->platform . ')'
            : $this->payment_method;
    }
}
