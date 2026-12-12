<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RaffleDraw extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'employee_type_category',
        'winners_requested',
        'status',
    ];

    public function winners()
    {
        return $this->hasMany(RaffleWinner::class);
    }
}