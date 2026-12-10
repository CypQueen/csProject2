<?php

namespace App\Models\Concerns;

trait HasTranslations
{
    public function translation(?string $locale = null): ?object
    {
        $locale ??= app()->getLocale();
        $translations = $this->relationLoaded('translations') ? $this->translations : $this->translations()->get();

        return $translations->firstWhere('locale', $locale) ?? $translations->firstWhere('locale', 'ar');
    }

    public function translated(string $attribute, ?string $locale = null): ?string
    {
        return $this->translation($locale)?->{$attribute};
    }
}
