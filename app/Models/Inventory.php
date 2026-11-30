<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    protected $table = 'inventory';

    protected $guarded = ['id'];

    protected $casts = ['date' => \App\Casts\DateOnly::class];

    public function available(): int
    {
        return max(0, $this->total - $this->sold - $this->blocked);
    }
}
