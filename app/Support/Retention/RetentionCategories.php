<?php

declare(strict_types=1);

namespace App\Support\Retention;

use App\Contracts\Retention\RetentionCategoryInterface;

class RetentionCategories
{
    /**
     * @param  iterable<RetentionCategoryInterface>  $categories
     */
    public function __construct(private readonly iterable $categories = []) {}

    /**
     * @param  list<string>  $keys
     * @return list<RetentionCategoryInterface>
     */
    public function select(array $keys = []): array
    {
        $selected = [];

        foreach ($this->categories as $category) {
            if ($keys === [] || in_array($category->key(), $keys, true)) {
                $selected[] = $category;
            }
        }

        return $selected;
    }
}
