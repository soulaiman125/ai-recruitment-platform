<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Hidden(['payload', 'user_id'])]
class CoachRecording extends Model
{
    protected $fillable = ['kind', 'format', 'user_id', 'payload'];
}
