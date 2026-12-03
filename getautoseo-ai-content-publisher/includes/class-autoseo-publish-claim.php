<?php
/**
 * Decide when a sync-table row can be published again.
 *
 * WordPress-free so Laravel unit tests can load it.
 * synced_at is stored with current_time('mysql') (site local time).
 * Callers convert that value to a UTC unix time before they ask
 * whether a 'publishing' row is still fresh.
 */

if (class_exists('AutoSEO_Publish_Claim')) {
    return;
}

class AutoSEO_Publish_Claim {

    /**
     * A publish that is still inside this window is in progress.
     * Older rows are stuck and can be claimed again.
     */
    const STALE_SECONDS = 300;

    /**
     * @param mixed $post_id
     * @return bool
     */
    public static function has_post_link($post_id) {
        if ($post_id === null || $post_id === '') {
            return false;
        }

        return (int) $post_id > 0;
    }

    /**
     * @param mixed $synced_at_utc_timestamp UTC unix time, or 0 when unknown
     * @param int|null $now_utc
     * @return bool
     */
    public static function publishing_is_fresh($synced_at_utc_timestamp, $now_utc = null) {
        $synced_at_utc_timestamp = (int) $synced_at_utc_timestamp;
        if ($synced_at_utc_timestamp <= 0) {
            return false;
        }

        $now_utc = $now_utc === null ? time() : (int) $now_utc;

        return $synced_at_utc_timestamp >= ($now_utc - self::STALE_SECONDS);
    }

    /**
     * Sync may keep the row as "already published" when a live post is
     * linked, or when a publish started recently and has no post yet.
     *
     * @param string $status
     * @param mixed $post_id
     * @param bool $publishing_is_fresh
     * @return bool
     */
    public static function sync_treats_row_as_published($status, $post_id, $publishing_is_fresh) {
        if (self::has_post_link($post_id)) {
            return true;
        }

        return $status === 'publishing' && $publishing_is_fresh;
    }

    /**
     * publish_article() may take this row.
     * pending is the normal case.
     * published or publishing with no post is a stuck row, except a
     * publish that is still inside the fresh window.
     *
     * @param string $status
     * @param mixed $post_id
     * @param bool $publishing_is_fresh
     * @return bool
     */
    public static function row_is_claimable($status, $post_id, $publishing_is_fresh) {
        if ($status === 'pending') {
            return true;
        }

        if (self::has_post_link($post_id)) {
            return false;
        }

        if ($status === 'publishing' && $publishing_is_fresh) {
            return false;
        }

        return $status === 'publishing' || $status === 'published';
    }
}
