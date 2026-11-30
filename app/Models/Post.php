<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Post extends Model
{
    /**
     * The table associated with the model.
     */
    protected $table = 'web_posts';

    public $timestamps = true;

    protected $fillable = [
        'category_id',
        'user_id',
        'title',
        'slug',
        'excerpt',
        'content',
        'thumbnail_path',
        'views_count',
        'is_published',
        'published_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (Post $post): void {
            if (blank($post->user_id) && Auth::check()) {
                $post->user_id = Auth::id();
            }
        });
    }

    public function postCategory()
    {
        return $this->belongsTo(PostCategory::class, 'category_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}