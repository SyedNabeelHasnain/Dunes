<?php

namespace App\Services;

use App\Models\Driver;
use App\Models\Vehicle;

class FleetDefaultAssignment
{
    /**
     * Update both sides of a default pairing within the caller's transaction.
     */
    public function synchronize(?int $driverId, ?int $vehicleId): void
    {
        $driver = $driverId === null ? null : Driver::query()->lockForUpdate()->findOrFail($driverId);
        $vehicle = $vehicleId === null ? null : Vehicle::query()->lockForUpdate()->findOrFail($vehicleId);

        if ($driver) {
            Vehicle::where('default_driver_id', $driver->id)
                ->when($vehicle, fn ($query) => $query->whereKeyNot($vehicle->id))
                ->update(['default_driver_id' => null]);
            $driver->update(['default_vehicle_id' => $vehicle?->id]);
        }

        if ($vehicle) {
            Driver::where('default_vehicle_id', $vehicle->id)
                ->when($driver, fn ($query) => $query->whereKeyNot($driver->id))
                ->update(['default_vehicle_id' => null]);
            $vehicle->update(['default_driver_id' => $driver?->id]);
        }
    }
}
