<?php
namespace App\Services;
use App\Models\BusinessProfile;
use App\Models\ContactChannel;
use App\Models\OfficeLocation;
use App\Models\SocialLink;
use Illuminate\Support\Facades\Cache;
class BusinessSettings {
    public static function public(): array { return Cache::remember(self::cacheKey(),3600,fn()=>[
        'profile'=>BusinessProfile::first(),
        'locations'=>OfficeLocation::with(['contacts' => fn ($query) => $query->where('is_public', true)->orderBy('sort_order')])->where('is_active',true)->orderBy('sort_order')->get(),
        'contacts'=>ContactChannel::whereNull('office_location_id')->where('is_public',true)->orderBy('sort_order')->get(),
        'social'=>SocialLink::query()->where('is_active',true)->orderBy('sort_order')->get(['id','platform','url','icon']),
    ]); }
    private static function cacheKey(): string
    {
        return 'business.public.'.(app(CompanyContext::class)->id() ?? 'console');
    }

    public static function forget(): void { Cache::forget(self::cacheKey()); }
}
