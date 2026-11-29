<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentSavings extends Model
{
    protected $table = 'ops_student_savings';

    public $timestamps = true;

    protected $fillable = [
        'student_id',
        'user_id',
        'date',
        'type',
        'amount',
        'description',
    ];

    protected $casts = [
        'date'   => 'date',
        'amount' => 'decimal:2',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}