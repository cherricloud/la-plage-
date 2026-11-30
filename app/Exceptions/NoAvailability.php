<?php

namespace App\Exceptions;

use RuntimeException;

class NoAvailability extends RuntimeException
{
    public function __construct(public string $roomType, public string $date)
    {
        parent::__construct("{$roomType} is sold out on {$date}.");
    }

    public function render()
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'sold_out', 'date' => $this->date], 409);
    }
}
