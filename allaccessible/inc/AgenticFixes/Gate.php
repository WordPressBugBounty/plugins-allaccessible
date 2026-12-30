<?php


if (!defined('ABSPATH')) {
    exit;
}

class AllAccessible_AgenticGate {

    /**
     * @param string $tier     Account tier from the API ('' / 'free' / 'starter' / 'legacy' / ...).
     * @param array  $features Feature keys from /validate, or an empty array when unknown.
     * @return bool True when the original-widget prompt should be shown.
     */
    public static function shows_original_widget_prompt($tier, $features) {
        $tier = (string) $tier;
        if ($tier === '' || $tier === 'free') {
            return false; // free has its own upgrade path
        }
        if (!is_array($features) || empty($features)) {
            return false; // unknown: let the server decide per action
        }
        return !in_array('agentic_fixes_approve', $features, true);
    }
}
