<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class TripDistance
{
    public function fromOdometer($startingKm, $endingKm): float
    {
        if (is_numeric($startingKm) && is_numeric($endingKm)
            && is_finite((float) $startingKm) && is_finite((float) $endingKm)
            && (float) $startingKm >= 0 && (float) $endingKm >= (float) $startingKm) {
            $distance = round((float) $endingKm - (float) $startingKm, 2);
            if (is_finite($distance)) {
                return $distance;
            }
        }

        throw ValidationException::withMessages([
            'end_km' => 'Please enter valid Starting KM and Ending KM readings. Ending KM must be greater than or equal to Starting KM.',
        ]);
    }
}
