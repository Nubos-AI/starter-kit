<?php

declare(strict_types=1);

namespace App\Support\Storage;

use Illuminate\Support\Str;

class UploadedFileName
{
    protected int $maxLength = 255;

    public function clean(string $name, string $fallback): string
    {
        $name = Str::afterLast(str_replace('\\', '/', $name), '/');
        $name = trim(Str::squish((string) preg_replace('/[\p{C}<>:"|?*]+/u', '', $name)), ' .');

        return mb_substr($name === '' ? $fallback : $name, 0, $this->maxLength);
    }

    public function withSuffix(string $name, string $suffix, string $extension): string
    {
        $ending = "-{$suffix}.{$extension}";

        return mb_substr(Str::beforeLast($name, '.'), 0, max(0, $this->maxLength - mb_strlen($ending))).$ending;
    }
}
