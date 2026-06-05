<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RateVehicle extends Model
{
    use HasFactory;

    protected $table = 'rate_vehicles';

    protected $fillable = [
        'vehicle_id',
        'distance_rates',
        'waiting_time_rates',
        'gratuity',
        'base_rate',
    ];

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }
}
