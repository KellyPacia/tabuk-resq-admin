<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PcrCrew extends Model
{
    protected $guarded = [];

    protected $table = 'pcr_crew';

    public function report()
    {
        return $this->belongsTo(PcrReport::class, 'pcr_report_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
