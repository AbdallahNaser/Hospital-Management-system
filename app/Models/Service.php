<?php

namespace App\Models;

use Database\Factories\ServicesFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Laravel\Passport\HasApiTokens;

/**
 * Class Services
 *
 * @version August 2, 2021, 12:09 pm UTC
 *
 * @property string $category
 * @property string $name
 * @property string $charges
 * @property string $doctors
 * @property sting $status
 * @property int $id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static ServicesFactory factory(...$parameters)
 * @method static Builder|Service newModelQuery()
 * @method static Builder|Service newQuery()
 * @method static Builder|Service query()
 * @method static Builder|Service whereCategory($value)
 * @method static Builder|Service whereCharges($value)
 * @method static Builder|Service whereCreatedAt($value)
 * @method static Builder|Service whereDoctors($value)
 * @method static Builder|Service whereId($value)
 * @method static Builder|Service whereName($value)
 * @method static Builder|Service whereStatus($value)
 * @method static Builder|Service whereUpdatedAt($value)
 * @mixin Model
 *
 * @property string $category_id
 * @property-read ServiceCategory $serviceCategory
 * @property-read Collection|\App\Models\Doctor[] $serviceDoctors
 * @property-read int|null $service_doctors_count
 *
 * @method static Builder|Service whereCategoryId($value)
 */
class Service extends Model implements HasMedia
{
    use HasApiTokens,HasFactory, InteractsWithMedia;

    protected $table = 'services';

    public $fillable = [
        'category_id',
        'name',
        'charges',
        'status',
        'short_description',
    ];

    const ALL = 2;

    const ACTIVE = 1;

    const DEACTIVE = 0;

    const TELEMED_ID = 1;

    const CHATMED_ID = 2;

    const GO_LIVE_ID = 3;

    const HOME_MED_ID = 4;

    const CORE_SERVICE_IDS = [
        self::TELEMED_ID,
        self::CHATMED_ID,
        self::GO_LIVE_ID,
        self::HOME_MED_ID,
    ];

    const CORE_SERVICES = [
        self::TELEMED_ID => [
            'key' => 'telemed',
            'name' => 'Telemedicine',
            'short_description' => 'Online video medical consultation.',
            'charges' => 500,
        ],
        self::CHATMED_ID => [
            'key' => 'chatmed',
            'name' => 'Chat Medical',
            'short_description' => 'Text-based medical consultation.',
            'charges' => 500,
        ],
        self::GO_LIVE_ID => [
            'key' => 'goLive',
            'name' => 'Go Live',
            'short_description' => 'Live interactive medical session.',
            'charges' => 500,
        ],
        self::HOME_MED_ID => [
            'key' => 'homemed',
            'name' => 'Home Medical',
            'short_description' => 'In-home medical visit service.',
            'charges' => 500,
        ],
    ];

    const STATUS = [
        self::ALL => 'All',
        self::ACTIVE => 'Active',
        self::DEACTIVE => 'Deactive',
    ];

    const ICON = 'icon';

    protected $appends = ['icon'];

    /**
     * The attributes that should be casted to native types.
     *
     * @var array
     */
    protected $casts = [
        'category_id' => 'integer',
        'name' => 'string',
        'charges' => 'string',
        'status' => 'boolean',
        'short_description' => 'string',
    ];

    /**
     * Validation rules
     *
     * @var array
     */
    public static $rules = [
        'name' => 'required|unique:services,name',
        'category_id' => 'required',
        'charges' => 'required|min:0|not_in:0',
        'doctors' => 'required',
        'short_description' => 'required|max:60',
        'icon' => 'required|mimes:svg,jpeg,png,jpg',
    ];

    /**
     * @return BelongsToMany
     */
    public function serviceDoctors(): BelongsToMany
    {
        return $this->belongsToMany(Doctor::class, 'service_doctor', 'service_id', 'doctor_id');
    }

    /**
     * @return BelongsTo
     */
    public function serviceCategory(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id','id');
    }

    /**
     * @return string
     */
    public function getIconAttribute(): string
    {
        /** @var Media $media */
        $media = $this->getMedia(self::ICON)->first();
        if (! empty($media)) {
            return $media->getFullUrl();
        }

        return asset('web/media/avatars/male.png');
    }


    public function doctors()
    {
        return $this->belongsToMany(Doctor::class, 'service_doctor')
            ->withPivot('activated', 'price');
    }

    /**
     * Restrict query to the four active core medical services (IDs 1..4).
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeActiveCore(Builder $query): Builder
    {
        return $query->whereIn('services.id', self::CORE_SERVICE_IDS)
            ->where('services.status', self::ACTIVE)
            ->orderBy('services.id', 'asc');
    }

    /**
     * Return the Flutter/API key for a core service (telemed, chatmed, goLive, homemed).
     *
     * @return string|null
     */
    public function getServiceKeyAttribute(): ?string
    {
        return self::CORE_SERVICES[$this->id]['key'] ?? null;
    }
}
