<?php
/**
 * Decide whether an update of an existing WordPress post may change
 * its publication date or status.
 *
 * Loaded by the plugin and by tests. This file does not call WordPress.
 */

class AutoSEO_Publication_Guard {

    const DATE_MATCH_TOLERANCE_SECONDS = 90;

    /**
     * Statuses a person can set in WordPress while they still control
     * when the post goes live. A content sync must not publish these.
     */
    private static $user_held_statuses = array('future', 'draft', 'pending', 'private');

    /**
     * @param array $post status, date_gmt
     * @param array $meta manual_date_override, manual_status_override, last_set_date_gmt
     * @param string|null $intended_gmt AutoSEO publication time in GMT, MySQL format
     * @param string $now_gmt Current GMT time, MySQL format
     * @return array
     */
    public static function decide(array $post, array $meta, $intended_gmt, $now_gmt) {
        $status = isset($post['status']) ? (string) $post['status'] : '';
        $current_gmt = isset($post['date_gmt']) ? (string) $post['date_gmt'] : '';
        $manual_date = !empty($meta['manual_date_override']);
        $manual_status = !empty($meta['manual_status_override']);
        $last_set = isset($meta['last_set_date_gmt']) ? (string) $meta['last_set_date_gmt'] : '';
        $intended_gmt = is_string($intended_gmt) && $intended_gmt !== '' ? $intended_gmt : null;
        $now_gmt = (string) $now_gmt;

        $user_holds_status = $manual_status || in_array($status, self::$user_held_statuses, true);
        $set_status = (!$user_holds_status && $status === 'publish') ? 'publish' : null;

        $user_owns_date = $manual_date;
        $persist_manual = false;
        $reason = 'date-unchanged';

        if (!$user_owns_date && $last_set !== '' && !self::same_moment($last_set, $current_gmt)) {
            $user_owns_date = true;
            $persist_manual = true;
            $reason = 'date-differs-from-last-autoseo-date';
        }

        // Only a post that is already live can take a new AutoSEO date.
        // Cap a future AutoSEO date to now so WordPress does not turn the
        // live post into a scheduled post.
        $write_gmt = null;
        if ($intended_gmt !== null && $status === 'publish' && !$user_holds_status) {
            $write_gmt = self::cap_to_now($intended_gmt, $now_gmt);
        }

        if (!$user_owns_date && $last_set === '' && $write_gmt !== null && self::has_date($current_gmt) && !self::same_moment($write_gmt, $current_gmt)) {
            $user_owns_date = true;
            $persist_manual = true;
            $reason = 'legacy-date-differs-from-autoseo';
        }

        if (!$user_owns_date && $last_set === '' && $status !== 'publish' && $intended_gmt !== null && self::has_date($current_gmt) && !self::same_moment($intended_gmt, $current_gmt)) {
            $user_owns_date = true;
            $persist_manual = true;
            $reason = 'scheduled-post-date-kept';
        }

        $set_date_gmt = null;
        $persist_last = null;

        if ($user_owns_date) {
            if ($reason === 'date-unchanged') {
                $reason = 'user-date-kept';
            }
        } elseif ($write_gmt !== null && !self::same_moment($write_gmt, $current_gmt)) {
            $set_date_gmt = $write_gmt;
            $persist_last = $write_gmt;
            $reason = ($intended_gmt !== null && $write_gmt !== $intended_gmt)
                ? 'future-date-capped-to-now'
                : 'autoseo-date-applied';
        } elseif (self::has_date($current_gmt) && ($last_set === '' || !self::same_moment($last_set, $current_gmt))) {
            $persist_last = $current_gmt;
            $reason = $user_holds_status ? 'status-kept' : 'date-already-matches';
        } elseif ($user_holds_status) {
            $reason = 'status-kept';
        }

        return array(
            'set_status' => $set_status,
            'set_date_gmt' => $set_date_gmt,
            'persist_manual_date_override' => $persist_manual,
            'persist_last_set_date_gmt' => $persist_last,
            'user_owns_date' => $user_owns_date,
            'user_holds_status' => $user_holds_status,
            'reason' => $reason,
        );
    }

    /**
     * True when two MySQL datetimes are the same moment.
     * Both values are read as UTC. A gap of up to 90 seconds still matches,
     * so a timezone rounding difference is not treated as a user edit.
     *
     * @param string|null $a
     * @param string|null $b
     * @return bool
     */
    public static function same_moment($a, $b) {
        $left = self::utc_timestamp($a);
        $right = self::utc_timestamp($b);
        if ($left === null || $right === null) {
            return false;
        }

        $gap = $left - $right;
        if ($gap < 0) {
            $gap = -$gap;
        }

        return $gap <= self::DATE_MATCH_TOLERANCE_SECONDS;
    }

    /**
     * @param string $intended_gmt
     * @param string $now_gmt
     * @return string
     */
    public static function cap_to_now($intended_gmt, $now_gmt) {
        $intended_ts = self::utc_timestamp($intended_gmt);
        $now_ts = self::utc_timestamp($now_gmt);
        if ($intended_ts !== null && $now_ts !== null && $intended_ts > $now_ts) {
            return $now_gmt;
        }

        return $intended_gmt;
    }

    /**
     * @param string|null $value
     * @return bool
     */
    private static function has_date($value) {
        return self::utc_timestamp($value) !== null;
    }

    /**
     * @param string|null $value
     * @return int|null
     */
    private static function utc_timestamp($value) {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '' || $value === '0000-00-00 00:00:00') {
            return null;
        }

        $timestamp = strtotime($value . ' +0000');
        if ($timestamp === false) {
            return null;
        }

        return $timestamp;
    }
}
