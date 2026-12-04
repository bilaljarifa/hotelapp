<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'hotel_id', 'reservation_id', 'invoice_number', 'items', 'subtotal_mad',
        'tax_mad', 'total_mad', 'payment_status', 'payment_method', 'issued_at',
    ];

    protected $casts = [
        'items' => 'array', 'subtotal_mad' => 'decimal:2', 'tax_mad' => 'decimal:2',
        'total_mad' => 'decimal:2', 'issued_at' => 'datetime',
    ];
}
