<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'name', 'description', 'price', 'stock', 'image', 'rating', 'prepTime', 'category',
        'has_size_option', 'large_price_extra', 'has_sugar_option', 'has_ice_option',
    ];

    protected $casts = [
        'has_size_option' => 'boolean',
        'large_price_extra' => 'integer',
        'has_sugar_option' => 'boolean',
        'has_ice_option' => 'boolean',
    ];

    /** Allowed variant values. The first value of each list is the default. */
    public const SIZES = ['Regular', 'Large'];
    public const SUGAR_LEVELS = ['Normal', 'Less', 'No Sugar'];
    public const ICE_LEVELS = ['Normal', 'Less', 'No Ice'];

    /**
     * Check the variant a customer picked against the options this product
     * offers. Options the product does not have are dropped; a missing choice
     * gets the default. Returns null when a value is not allowed.
     *
     * @return array{variant: array, extra: int}|null
     */
    public function resolveVariant(?array $chosen): ?array
    {
        $chosen = $chosen ?? [];
        $variant = [];
        $extra = 0;

        $options = [
            'size' => [$this->has_size_option, self::SIZES],
            'sugar' => [$this->has_sugar_option, self::SUGAR_LEVELS],
            'ice' => [$this->has_ice_option, self::ICE_LEVELS],
        ];

        foreach ($options as $key => [$enabled, $allowed]) {
            if (!$enabled) {
                continue;
            }
            $value = $chosen[$key] ?? $allowed[0];
            if (!in_array($value, $allowed, true)) {
                return null;
            }
            $variant[$key] = $value;
        }

        if (($variant['size'] ?? null) === 'Large') {
            $extra = (int) $this->large_price_extra;
        }

        return ['variant' => $variant, 'extra' => $extra];
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }
}
