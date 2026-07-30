<?php

declare(strict_types=1);

namespace Blockshift\Multilingual\Providers;

use Blockshift\Multilingual\Contracts\MultilingualProviderInterface;

abstract class AbstractMultilingualProvider implements MultilingualProviderInterface
{
    public function filterTaxonomies(array $terms, string $lang): array
    {
        if ($lang === '') {
            return $terms;
        }

        return array_values(
            array_filter(
                $terms,
                function (mixed $term) use ($lang): bool {
                    if (is_array($term) && isset($term['lang'])) {
                        return $term['lang'] === $lang;
                    }

                    if (is_object($term) && isset($term->lang)) {
                        return $term->lang === $lang;
                    }

                    return true;
                }
            )
        );
    }
}
