<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Catatan bahwa sebuah pesanan pernah ditawarkan ke seorang driver. */
class RideOffer extends Model
{
    protected $fillable = ['ride_id', 'driver_id'];
}
