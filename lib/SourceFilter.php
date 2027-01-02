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
        $filter = trim($get['filter']);
        // json_encode() returns false on malformed UTF-8, which would render
        // `let searchTerm = ;` and break the entire Sources script.
        if (preg_match('//u', $filter) !== 1) {
            return '';
        }
        return $filter;
    }
}
