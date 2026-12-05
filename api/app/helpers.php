<?php

if (! function_exists('normalizeAnswer')) {
    /**
     * Normalize a learner answer for comparison: trim, collapse spaces,
     * lowercase, and strip Arabic diacritics so "مُحَمَّد" == "محمد".
     */
    function normalizeAnswer(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : json_encode($value);
        $value = trim($value);
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return mb_strtolower($value);
    }
}
