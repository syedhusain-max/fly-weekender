<?php

namespace App\Contracts;

use App\Data\SearchIntentDTO;

interface IntentParserInterface
{
    /**
     * Parse natural-language travel input into a normalized SearchIntentDTO.
     *
     * @param  array<string, mixed>  $defaults
     */
    public function parse(string $rawQuery, array $defaults = []): SearchIntentDTO;
}

