<?php
namespace Noiiolelo;

/**
 * Extracts the initial Sources-tab filter from request query parameters.
 */
final class SourceFilter
{
    public static function fromRequest(array $get): string
    {
        if (!isset($get['filter']) || !is_string($get['filter'])) {
            return '';
        }
        return trim($get['filter']);
    }
}
