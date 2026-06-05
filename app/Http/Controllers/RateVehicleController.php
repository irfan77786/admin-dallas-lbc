<?php

namespace App\Http\Controllers;

use App\Models\RateVehicle;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RateVehicleController extends Controller
{
    public function showByVehicle($vehicleId)
    {
        $vehicle = Vehicle::findOrFail($vehicleId);
        $rate = RateVehicle::where('vehicle_id', $vehicle->id)->first();

        if (!$rate) {
            return response()->json([
                'exists' => false,
                'vehicle_id' => $vehicle->id,
                'data' => [
                    'distance_rates' => [],
                    'waiting_time_rates' => [],
                    'gratuity' => 0,
                    'base_rate' => 0,
                ],
            ]);
        }

        return response()->json([
            'exists' => true,
            'id' => $rate->id,
            'vehicle_id' => $vehicle->id,
            'data' => [
                'distance_rates' => json_decode($rate->distance_rates ?: '[]', true),
                'waiting_time_rates' => json_decode($rate->waiting_time_rates ?: '[]', true),
                'gratuity' => (float) ($rate->gratuity ?: 0),
                'base_rate' => (float) ($rate->base_rate ?: 0),
            ],
        ]);
    }

    public function update($id, Request $request)
    {
        $validated = $request->validate([
            'distance_rates' => 'array',
            'waiting_time_rates' => 'array',
            'gratuity' => 'nullable|numeric',
            'base_rate' => 'nullable|numeric',
        ]);

        $rate = RateVehicle::findOrFail($id);
        if (isset($validated['distance_rates'])) {
            $rate->distance_rates = json_encode(self::normalizeRates($validated['distance_rates']));
        }
        if (isset($validated['waiting_time_rates'])) {
            $rate->waiting_time_rates = json_encode(self::normalizeTimeRates($validated['waiting_time_rates']));
        }
        if (array_key_exists('gratuity', $validated)) {
            $rate->gratuity = $validated['gratuity'] ?? 0;
        }
        if (array_key_exists('base_rate', $validated)) {
            $rate->base_rate = $validated['base_rate'] ?? 0;
        }
        $rate->save();

        return response()->json([
            'message' => 'Rate updated',
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'vehicle_id' => 'required|exists:vehicles,id',
            'distance_rates' => 'array',
            'waiting_time_rates' => 'array',
            'gratuity' => 'nullable|numeric',
            'base_rate' => 'nullable|numeric',
        ]);

        $rate = RateVehicle::firstOrNew([
            'vehicle_id' => $validated['vehicle_id'],
        ]);
        $rate->distance_rates = json_encode(self::normalizeRates($validated['distance_rates'] ?? []));
        $rate->waiting_time_rates = json_encode(self::normalizeTimeRates($validated['waiting_time_rates'] ?? []));
        $rate->gratuity = $validated['gratuity'] ?? 0;
        $rate->base_rate = $validated['base_rate'] ?? 0;
        $rate->save();

        return response()->json([
            'id' => $rate->id,
            'message' => 'Rate created',
        ]);
    }

    public function destroy($id)
    {
        $rate = RateVehicle::findOrFail($id);
        $rate->delete();

        return response()->json([
            'message' => 'Rate deleted',
        ]);
    }

    private static function normalizeRates(array $rates): array
    {
        return array_map(function ($item) {
            return [
                'distance' => (string) ($item['distance'] ?? ''),
                'rate' => (float) ($item['rate'] ?? 0),
                '_id' => (string) ($item['_id'] ?? Str::lower(Str::random(24))),
            ];
        }, $rates);
    }

    private static function normalizeTimeRates(array $rates): array
    {
        return array_map(function ($item) {
            return [
                'time' => (string) ($item['time'] ?? ''),
                'rate' => (float) ($item['rate'] ?? 0),
                '_id' => (string) ($item['_id'] ?? Str::lower(Str::random(24))),
            ];
        }, $rates);
    }
}
