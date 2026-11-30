<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class GalleryItem extends Model
{
    protected $table = 'web_gallery_items';

    public $timestamps = true;

    protected $fillable = [
        'gallery_id',
        'type',
        'file_or_url',
        'caption',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (GalleryItem $item): void {
            if (blank($item->created_by) && Auth::check()) {
                $item->created_by = Auth::id();
            }
        });
    }

    public function gallery()
    {
        return $this->belongsTo(Gallery::class, 'gallery_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}