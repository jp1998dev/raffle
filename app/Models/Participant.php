<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Participant extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'source_employee_id',
        'designation',
        'employee_type',
        'reported_service',
        'is_senior_core',
        'president_status',
        'is_registered',
        'registered_at',
        'has_won',
    ];

    protected $casts = [
        'is_registered' => 'boolean',
        'has_won' => 'boolean',
        'registered_at' => 'datetime',
        'is_senior_core' => 'boolean',
    ];

    public function wins()
    {
        return $this->hasMany(RaffleWinner::class);
    }
}
