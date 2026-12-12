<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RaffleWinner extends Model
{
    use HasFactory;

    protected $table = 'raffle_winners';

    protected $fillable = [
        'raffle_draw_id',
        'participant_id',
        'draw_order',
    ];

    public function draw()
    {
        return $this->belongsTo(RaffleDraw::class, 'raffle_draw_id');
    }

    public function participant()
    {
        return $this->belongsTo(Participant::class, 'participant_id');
    }
}