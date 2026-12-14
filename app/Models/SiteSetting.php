<?php

namespace App\Models;

use App\Observers\SiteSettingObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy(SiteSettingObserver::class)]
class SiteSetting extends Model
{
    public const ?string CREATED_AT = null;

    protected $fillable = [
        'key',
        'value',
    ];
}
