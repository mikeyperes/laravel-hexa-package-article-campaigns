<?php

namespace hexa_package_article_campaigns\Scheduling;

/** When a campaign's next automatic article may start. It decides from counts alone and reads nothing itself. */
final class AutoWritingPace
{
    /**
     * Why no article starts now, or null when one may.
     *
     * @param int $occupied articles of this window that are published, being written or kept with text
     * @param int $failed articles of this window that failed without text
     * @param int $limit articles the campaign makes per window
     * @param bool $due whether the campaign's own next start time has come
     * @param int $retries how many failed articles a window may replace
     */
    public static function hold(int $occupied, int $failed, int $limit, bool $due, int $retries): ?string
    {
        if ($occupied >= max(1, $limit)) {
            return 'full';
        }
        if ($failed > $retries) {
            return 'retries_used';
        }

        // A failed article is replaced at once; its slot is already due.
        return $due || $failed > 0 ? null : 'not_due';
    }
}
