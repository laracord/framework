<?php

namespace Laracord\Tests\Fixtures\Concerns;

trait HasProperties
{
    /**
     * The handled values.
     */
    public array $handled = [];

    /**
     * Make a new instance with the given properties.
     */
    public static function with(array $properties): static
    {
        $instance = new static;

        foreach ($properties as $key => $value) {
            $instance->{$key} = $value;
        }

        return $instance;
    }
}
