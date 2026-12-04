<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Room extends Model
{
    public $timestamps = false;

    protected function status(): Attribute
    {
        return Attribute::get(fn (string $value) => match ($value) {
            'maintenance' => 'out_of_service',
            'cleaning' => 'cleaning_needed',
            default => $value,
        });
    }
}
