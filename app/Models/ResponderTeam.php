<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResponderTeam extends Model
{
    protected $guarded = [];

    public function ambulance()
    {
        return $this->belongsTo(Ambulance::class);
    }
}
