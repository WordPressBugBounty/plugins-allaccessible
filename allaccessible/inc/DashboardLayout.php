<?php
/**
 * Dashboard Layout — Site Overview hero.
 *
 * Public helpers:
 *   - aacb_render_overview_hero( $extras = [], $opts = [] )  The Site Overview hero.
 *   - aacb_info_tip( $text )                                 Accessible CSS tooltip.
 *   - aacb_ov_dial( $score, $band )                          Inline SVG score dial.
 *
 * @package AllAccessible
 * @since   2.0.0
 */

if (!defined('ABSPATH')) {
    die('You are not allowed to call this page directly.');
}

if (!function_exists('aacb_app_url')) {
    /**
     * Deep link into app.allaccessible.org for this site.
     *
     * Connected site: https://app.allaccessible.org/site/{token}/{subdomainId}{/path}
     * where {token} is the site token from /validate (siteID) and {subdomainId}
     * is the stored aacb_siteID integer. Both segments are required by the app's
     * per-site routes; a token alone 404s. Not connected: app root + path.
     *
     * @param string $path optional path under the site: 'tasks', 'coverage',
     *                     'reports', 'accessibility-audits', 'image-manager'.
     *                     Account-level pages (billing) are not per-site.
     */
    function aacb_app_url($path = '') {
        $base  = 'https://app.allaccessible.org';
        $path  = ($path === '' || $path === null) ? '' : '/' . ltrim((string) $path, '/');
        $sub   = (int) get_option('aacb_siteID');
        $token = '';
        if ($sub && class_exists('AllAccessible_ApiClient')) {
            $opts = AllAccessible_ApiClient::get_instance()->get_site_options();
            if ($opts && !is_wp_error($opts) && !empty($opts->siteID)) {
                $token = (string) $opts->siteID;
            }
        }
        if ($token === '') {
            return $base . $path;
        }
        return sprintf('%s/site/%s/%d%s', $base, rawurlencode($token), $sub, $path);
    }
}

/**
 * Render the four-up dashboard hero stat row.
 *
 * Tiles: Site Score · Pages Audited · Pending Fixes · Plan Usage.
 *
 * @param string $account_tier  free|trial|starter|legacy|enterprise|unknown
 * @param object $site_options  /validate response — must expose ->usageSummary if usage data exists
 * @param array  $extras        optional data injected from the page:
 *                                - 'site_score'          int|null  0-100
 *                                - 'pages_scanned'       int|null
 *                                - 'pages_audited_ts'    int[]  per-page last_scan unix ts (2.2)
 *                                - 'pending_fixes'       int|null
 *                                - 'active_fixes'        int|null
 *                                - 'fixes_url'           string
 *                                - 'images_total'        int|null  live alt_text_data count
 *                                - 'images_ai_generated' int|null  subset with AI alt text
 *                                - 'images_pending'      int|null  AI suggested, awaiting review
 */
if (!function_exists('aacb_info_tip')) {
    /**
     * Tiny accessible "ⓘ" affordance for a stat/card label. 
     * 
     * @param string $text Short plain-text explanation (one or two sentences).
     */
    function aacb_info_tip($text) {
        $text = (string) $text;
        if ($text === '') {
            return '';
        }
        return '<span class="aacb-info-tip" tabindex="0" role="note" aria-label="' . esc_attr($text) . '">'
            . 'i<span class="aacb-info-tip__bubble" aria-hidden="true">' . esc_html($text) . '</span>'
            . '</span>';
    }
}

if (!function_exists('aacb_ov_dial')) {
    /**
     * Score dial for the Site Overview hero.
     */
    function aacb_ov_dial($score, $band) {
        $has = is_int($score);
        $val = $has ? max(0, min(100, $score)) : 0;
        $r = 40; $cx = 52; $cy = 52;
        $circ = 2 * M_PI * $r;
        $off  = $circ * (1 - $val / 100);
        $colors = array(
            'ok'      => '#16a34a',
            'primary' => '#2563eb',
            'warn'    => '#d97706',
            'danger'  => '#dc2626',
            'none'    => '#94a3b8',
        );
        $stroke = isset($colors[$band]) ? $colors[$band] : $colors['primary'];
        ob_start();
        ?>
        <svg width="104" height="104" viewBox="0 0 104 104" role="img"
             aria-label="<?php echo esc_attr(sprintf(
                /* translators: %s: accessibility score 0-100 or em-dash */
                __('Accessibility score %s out of 100', 'allaccessible'),
                $has ? (string) $val : '—'
             )); ?>">
            <circle cx="<?php echo $cx; ?>" cy="<?php echo $cy; ?>" r="<?php echo $r; ?>" fill="none" stroke="#e2e8f0" stroke-width="8"/>
            <?php if ($has) : ?>
                <circle cx="<?php echo $cx; ?>" cy="<?php echo $cy; ?>" r="<?php echo $r; ?>" fill="none"
                        stroke="<?php echo esc_attr($stroke); ?>" stroke-width="8" stroke-linecap="round"
                        stroke-dasharray="<?php echo esc_attr($circ); ?>"
                        stroke-dashoffset="<?php echo esc_attr($off); ?>"
                        transform="rotate(-90 <?php echo $cx; ?> <?php echo $cy; ?>)"/>
            <?php endif; ?>
            <text x="<?php echo $cx; ?>" y="<?php echo $cy - 2; ?>" text-anchor="middle" dominant-baseline="central"
                  font-family="ui-monospace, SFMono-Regular, Menlo, monospace" font-size="30" font-weight="700"
                  fill="<?php echo esc_attr($stroke); ?>"><?php echo esc_html($has ? (string) $val : '—'); ?></text>
            <?php if ($has) : ?>
                <text x="<?php echo $cx; ?>" y="<?php echo $cy + 22; ?>" text-anchor="middle" dominant-baseline="central"
                      font-family="var(--aacx-font-sans, sans-serif)" font-size="11" font-weight="600"
                      letter-spacing="1" fill="#94a3b8">/ 100</text>
            <?php endif; ?>
        </svg>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('aacb_render_overview_hero')) {
    /**
     * Site Overview hero.
     *
     * @param array $extras Same hero context SettingsPage builds (site_score,
     *                      remediation_score, pages_scanned, pending_fixes,
     *                      manual_required_count, ai_resolved_count,
     *                      images_ai_generated, images_total, usage_bars, ...).
     * @param array $opts   has_agentic(bool), preview_url, dashboard_url,
     *                      fixes_url, issues_anchor.
     */
    function aacb_render_overview_hero($extras, $opts = array()) {
        $extras = is_array($extras) ? $extras : array();
        $opts   = is_array($opts)   ? $opts   : array();

        $score = (isset($extras['site_score']) && $extras['site_score'] !== null)
            ? (int) round((float) $extras['site_score']) : null;
        $remediation = (isset($extras['remediation_score']) && $extras['remediation_score'] !== null)
            ? (int) round((float) $extras['remediation_score']) : null;
        $is_live   = !empty($extras['is_live_estimate']);
        $pages     = isset($extras['pages_scanned']) ? (int) $extras['pages_scanned'] : null;
        $pending   = (int) ($extras['pending_fixes'] ?? 0);
        $manual    = (int) ($extras['manual_required_count'] ?? 0);
        $ai_res    = (int) ($extras['ai_resolved_count'] ?? 0);
        $alt_ai    = (int) ($extras['images_ai_generated'] ?? 0);
        $img_total = (int) ($extras['images_total'] ?? 0);

        $pv_cur = null; $pv_lim = null;
        if (!empty($extras['usage_bars']) && is_array($extras['usage_bars'])) {
            foreach ($extras['usage_bars'] as $bar) {
                if (is_array($bar) && isset($bar['limit'])) { // first bar = pageviews
                    $pv_cur = (int) ($bar['current'] ?? 0);
                    $pv_lim = (int) $bar['limit'];
                    break;
                }
            }
        }

        $has_agentic   = !empty($opts['has_agentic']);
        $preview_url   = isset($opts['preview_url'])   ? (string) $opts['preview_url']   : '';
        $dashboard_url = isset($opts['dashboard_url']) ? (string) $opts['dashboard_url'] : '';
        $fixes_url     = isset($opts['fixes_url'])     ? (string) $opts['fixes_url']     : admin_url('admin.php?page=aacb-agentic-fixes');
        $issues_anchor = isset($opts['issues_anchor']) ? (string) $opts['issues_anchor'] : '#aacb-overview-issues';
        $pages_url     = isset($opts['pages_url'])     ? (string) $opts['pages_url']     : '';

        $sched = isset($opts['schedule']) && is_array($opts['schedule']) ? $opts['schedule'] : null;
        $cad_header = ''; $cad_freq = ''; $cad_last = ''; $cad_next = '';
        if ($sched) {
            $freq      = (string) ($sched['scanFrequency'] ?? '');
            $last_at   = $sched['lastScanAt'] ?? null;
            $next_at   = $sched['nextScanAt'] ?? null;
            $freq_word = array(
                'daily'   => __('Daily', 'allaccessible'),
                'weekly'  => __('Weekly', 'allaccessible'),
                'monthly' => __('Monthly', 'allaccessible'),
                'never'   => __('On-demand', 'allaccessible'),
            );
            if (isset($freq_word[$freq])) {
                $cad_freq = $freq_word[$freq];
            } elseif (!empty($sched['scanFrequencyDays'])) {
                $cad_freq = sprintf(
                    /* translators: %s: number of days between scans */
                    __('Every %s days', 'allaccessible'),
                    number_format_i18n((int) $sched['scanFrequencyDays'])
                );
            }
            if ($cad_freq !== '' || $last_at) {
                // 'never' = no recurring schedule (e.g. free tier) — scans are
                // on-demand, so don't label them "Scheduled".
                $cad_header = ($freq === 'never')
                    ? __('Scans', 'allaccessible')
                    : __('Scheduled scans', 'allaccessible');
                $now = current_time('timestamp');
                if ($last_at && ($lt = strtotime($last_at))) {
                    $cad_last = sprintf(
                        /* translators: %s: human time diff, e.g. "2 hours" */
                        __('%s ago', 'allaccessible'),
                        human_time_diff($lt, $now)
                    );
                } else {
                    $cad_last = __('No scans yet', 'allaccessible');
                }
                if ($freq !== 'never' && $next_at && ($nt = strtotime($next_at))) {
                    $cad_next = $nt > $now
                        ? sprintf(/* translators: %s: human time diff */ __('in %s', 'allaccessible'), human_time_diff($now, $nt))
                        : __('due now', 'allaccessible');
                }
            }
        }
        $has_cadence = ($cad_header !== '');

        // ── 2.2 Coverage + freshness ─────────────────────────────────────
        // A score only means something when most of the site has been audited
        // and the audit is recent. Decide that first; the score band comes second.
        $local_total = isset($extras['pages_total_local']) ? (int) $extras['pages_total_local'] : 0;
        $now_ts  = current_time('timestamp');
        $freq_key = $sched ? (string) ($sched['scanFrequency'] ?? '') : '';
        $last_ts = ($sched && !empty($sched['lastScanAt'])) ? strtotime($sched['lastScanAt']) : false;
        $next_ts = ($sched && !empty($sched['nextScanAt'])) ? strtotime($sched['nextScanAt']) : false;
        $cad_days = $sched ? (int) ($sched['scanFrequencyDays'] ?? 0) : 0;
        if ($cad_days <= 0) {
            $cad_map  = array('daily' => 1, 'weekly' => 7, 'monthly' => 30, 'never' => 90);
            $cad_days = isset($cad_map[$freq_key]) ? $cad_map[$freq_key] : 30;
        }
        $coverage_low = ($pages !== null && $local_total >= 4 && $pages < ($local_total / 2));
        // 2.2: freshness is per page. A page checked longer than 2× the
        // cadence ago is stale even if the site-wide crawl is newer; the
        // most recent page check counts as "last scan" for the caveat.
        $stale_limit  = 2 * $cad_days * DAY_IN_SECONDS;
        $page_ts      = (isset($extras['pages_audited_ts']) && is_array($extras['pages_audited_ts'])) ? array_filter(array_map('intval', $extras['pages_audited_ts'])) : array();
        $stale_pages  = 0; $oldest_ts = false;
        foreach ($page_ts as $pts) {
            if (($now_ts - $pts) > $stale_limit) { $stale_pages++; if ($oldest_ts === false || $pts < $oldest_ts) $oldest_ts = $pts; }
            if ($last_ts === false || $pts > $last_ts) $last_ts = $pts;
        }
        $stale        = $page_ts ? ($stale_pages > 0) : ($last_ts && ($now_ts - $last_ts) > $stale_limit);
        // One clock. With per-page data, the whole site was last covered when
        // its OLDEST page was checked, so the cadence rows count from there
        // and agree with the caveat. The schedule's own stamp tracks the last
        // fix generated, which never moves on a clean site and used to show a
        // third, unrelated age ("Last 5 months ago" beside "over 6 months").
        if ($page_ts) {
            $covered_ts = min($page_ts);
            $next_ts    = ($freq_key !== 'never') ? $covered_ts + $cad_days * DAY_IN_SECONDS : false;
            if ($has_cadence) {
                /* translators: %s: human time diff, e.g. "2 hours" */
                $cad_last = sprintf(__('%s ago', 'allaccessible'), human_time_diff($covered_ts, $now_ts));
                if ($next_ts) {
                    $cad_next = $next_ts > $now_ts
                        ? sprintf(/* translators: %s: human time diff */ __('in %s', 'allaccessible'), human_time_diff($now_ts, $next_ts))
                        : __('due now', 'allaccessible');
                }
            }
        }
        $overdue      = ($next_ts && $next_ts < $now_ts && $freq_key !== 'never');
        $needs_scan   = ($score === null) || $coverage_low || $stale || $overdue;
        $open_issues  = $pending + $manual;
        if ($overdue) {
            $cad_next = __('Overdue', 'allaccessible');
        }

        // Verdict + score band. Ring color always follows the score; the
        // headline follows coverage. NOTE: never claim "compliant" /
        // "compliance" — legal-exposure phrasing (see legal language audit).
        if ($score === null) {
            $band = 'none'; $accent = 'var(--aacx-slate-400)';
        } elseif ($score >= 90) {
            $band = 'ok'; $accent = 'var(--aacx-ok-600)';
        } elseif ($score >= 75) {
            $band = 'primary'; $accent = 'var(--aacx-primary-600)';
        } elseif ($score >= 50) {
            $band = 'warn'; $accent = 'var(--aacx-warn-600)';
        } else {
            $band = 'danger'; $accent = 'var(--aacx-danger-600)';
        }
        if ($score === null) {
            $verdict = __('Run your first scan', 'allaccessible');
        } elseif ($coverage_low || $stale || $overdue) {
            $verdict = $open_issues > 0
                ? sprintf(
                    /* translators: %s: number of open issues */
                    _n('%s issue open on the pages we\'ve checked', '%s issues open on the pages we\'ve checked', $open_issues, 'allaccessible'),
                    number_format_i18n($open_issues)
                )
                : __('Nothing open on the pages we\'ve checked', 'allaccessible');
        } elseif ($score >= 90) {
            $verdict = $open_issues > 0
                ? sprintf(
                    /* translators: %s: number of open issues */
                    _n('Looking good, %s issue left', 'Looking good, %s issues left', $open_issues, 'allaccessible'),
                    number_format_i18n($open_issues)
                )
                : __('Looking good. Nothing open.', 'allaccessible');
        } elseif ($score >= 75) {
            $verdict = __('Good, a few fixes to go', 'allaccessible');
        } elseif ($score >= 50) {
            $verdict = __('Needs attention', 'allaccessible');
        } else {
            $verdict = __('Needs work. Start with the top issues', 'allaccessible');
        }

        // Caveat line (amber): why the score should not be trusted yet.
        $caveat_bits = array();
        if ($coverage_low) {
            $caveat_bits[] = sprintf(
                /* translators: 1: pages audited, 2: pages on this site */
                esc_html__('Only %1$s of %2$s pages on this site have been audited.', 'allaccessible'),
                '<b>' . esc_html(number_format_i18n($pages)) . '</b>',
                '<b>' . esc_html(number_format_i18n($local_total)) . '</b>'
            );
        }
        if ($stale && $stale_pages > 0 && $oldest_ts) {
            $caveat_bits[] = sprintf(
                /* translators: 1: stale page count, 2: pages audited, 3: human time diff */
                esc_html__('%1$s of %2$s audited pages were last checked over %3$s ago.', 'allaccessible'),
                '<b>' . esc_html(number_format_i18n($stale_pages)) . '</b>',
                '<b>' . esc_html(number_format_i18n(max($pages, $stale_pages))) . '</b>',
                '<b>' . esc_html(human_time_diff($oldest_ts, $now_ts)) . '</b>'
            );
        } elseif ($stale && $last_ts) {
            $caveat_bits[] = sprintf(
                /* translators: %s: human time diff */
                esc_html__('Last scan was %s ago.', 'allaccessible'),
                '<b>' . esc_html(human_time_diff($last_ts, $now_ts)) . '</b>'
            );
        } elseif ($overdue) {
            $caveat_bits[] = esc_html__('Your scheduled scan is overdue.', 'allaccessible');
        }
        if ($caveat_bits) {
            $caveat_bits[] = esc_html__('Run a scan to get a real picture.', 'allaccessible');
        }
        $caveat_html = implode(' ', $caveat_bits);

        // Sub-line (pre-escaped segments joined by a muted dot).
        $dot = ' <span style="color:var(--aacx-border);">·</span> ';
        if ($score === null) {
            $sub_html = esc_html__('Run a scan and AllAccessible agents will check every page for accessibility issues.', 'allaccessible');
        } else {
            $bits = array();
            if ($remediation !== null) {
                $bits[] = sprintf(
                    /* translators: %s: percentage with <b> wrapper */
                    esc_html__('%s%% of issues remediated', 'allaccessible'),
                    '<b>' . esc_html(number_format_i18n($remediation)) . '</b>'
                );
            }
            if (!$coverage_low && $pages !== null && $pages > 0) {
                $pg = sprintf(
                    esc_html(_n('%s page audited', '%s pages audited', $pages, 'allaccessible')),
                    '<b>' . esc_html(number_format_i18n($pages)) . '</b>'
                );
                if ($pages_url) {
                    $pg .= ' <a href="' . esc_url($pages_url) . '"'
                        . ' style="color:var(--aacx-primary-600);font-weight:var(--aacx-weight-semibold);white-space:nowrap;text-decoration:none;">'
                        . esc_html__('View pages', 'allaccessible') . ' →</a>';
                }
                $bits[] = $pg;
            }
            $sub_html = implode($dot, $bits);
        }

        // Smart action bar — single most important next step. Hidden when the
        // scan panel below the hero IS the next step.
        $act_class = ''; $act_icon = ''; $act_text = ''; $act_btn = '';
        if ($has_agentic && $pending > 0) {
            $act_class = 'aacb-ov-action--attention'; $act_icon = '⚡';
            $act_text = sprintf(
                esc_html(_n('%s fix is ready for your review', '%s fixes are ready for your review', $pending, 'allaccessible')),
                '<b>' . esc_html(number_format_i18n($pending)) . '</b>'
            );
            $act_btn = '<a href="' . esc_url($fixes_url) . '" class="aacx-v2__btn aacx-v2__btn--primary aacx-v2__btn--sm">'
                . esc_html__('Review fixes', 'allaccessible') . ' →</a>';
        } elseif ($manual > 0) {
            $act_class = 'aacb-ov-action--attention'; $act_icon = '⚠';
            $act_text = sprintf(
                esc_html(_n('%s issue needs a manual fix', '%s issues need a manual fix', $manual, 'allaccessible')),
                '<b>' . esc_html(number_format_i18n($manual)) . '</b>'
            );
            $act_btn = '<a href="' . esc_url($issues_anchor) . '" class="aacx-v2__btn aacx-v2__btn--secondary aacx-v2__btn--sm">'
                . esc_html__('View issues', 'allaccessible') . ' ↓</a>';
        } elseif (!$needs_scan) {
            $act_class = 'aacb-ov-action--clear'; $act_icon = '✓';
            $act_text = ($cad_freq !== '')
                ? sprintf(
                    /* translators: %s: scan cadence, e.g. "Monthly" */
                    esc_html__('Nothing needs you right now. AllAccessible agents re-check your site on a %s schedule.', 'allaccessible'),
                    '<b>' . esc_html(strtolower($cad_freq)) . '</b>'
                )
                : esc_html__('Nothing needs you right now.', 'allaccessible');
        }

        // Stat tiles — label, value, status in words. Only what we have data for.
        $tiles = array();
        $tiles[] = array(
            'label'  => __('Fixes live on your site ✦', 'allaccessible'),
            'value'  => number_format_i18n((int) ($extras['active_fixes'] ?? 0)),
            'unit'   => '',
            'status' => ($pending > 0)
                ? sprintf(esc_html(_n('%s more waiting for approval', '%s more waiting for approval', $pending, 'allaccessible')), number_format_i18n($pending))
                : (((int) ($extras['active_fixes'] ?? 0)) > 0 ? __('Applied by AllAccessible agents', 'allaccessible') : __('Nothing approved yet', 'allaccessible')),
            'tone'   => ($pending > 0) ? 'warn' : 'ai',
        );
        // The tile total mixes two kinds of work; say which is which so it
        // agrees with the "N fixes are ready for your review" strip.
        if ($pending > 0 && $manual > 0) {
            $waiting_status = sprintf(
                /* translators: 1: fixes waiting for approval, 2: issues that need a manual fix */
                _n('%1$s to approve · %2$s needs a manual fix', '%1$s to approve · %2$s need a manual fix', $manual, 'allaccessible'),
                number_format_i18n($pending),
                number_format_i18n($manual)
            );
        } elseif ($pending > 0) {
            /* translators: %s: fixes waiting for approval */
            $waiting_status = sprintf(_n('%s fix to approve', '%s fixes to approve', $pending, 'allaccessible'), number_format_i18n($pending));
        } else {
            /* translators: %s: issues that need a manual fix */
            $waiting_status = sprintf(_n('%s needs a manual fix', '%s need a manual fix', $manual, 'allaccessible'), number_format_i18n($manual));
        }
        $tiles[] = array(
            'label'  => __('Waiting for a person', 'allaccessible'),
            'value'  => number_format_i18n($open_issues),
            'unit'   => '',
            'status' => $open_issues > 0 ? $waiting_status : __('Queue is clear', 'allaccessible'),
            'tone'   => $open_issues > 0 ? 'warn' : 'ok',
        );
        if ($img_total > 0) {
            $img_pending = (int) ($extras['images_pending'] ?? 0);
            $tiles[] = array(
                'label'  => __('Images with alt text', 'allaccessible'),
                'value'  => number_format_i18n($alt_ai),
                /* translators: %s: total images */
                'unit'   => sprintf(__('of %s', 'allaccessible'), number_format_i18n($img_total)),
                'status' => $img_pending > 0
                    ? sprintf(esc_html(_n('%s suggestion waiting', '%s suggestions waiting', $img_pending, 'allaccessible')), number_format_i18n($img_pending))
                    : __('All reviewed', 'allaccessible'),
                'tone'   => $img_pending > 0 ? 'warn' : 'ok',
            );
        }
        if ($pv_lim) {
            $pv_pct = (int) min(100, round(((int) $pv_cur / max(1, $pv_lim)) * 100));
            $tiles[] = array(
                'label'  => __('Pageviews this month', 'allaccessible'),
                'value'  => number_format_i18n((int) $pv_cur),
                /* translators: %s: pageview allowance */
                'unit'   => sprintf(__('of %s', 'allaccessible'), number_format_i18n($pv_lim)),
                'status' => sprintf(
                    /* translators: %s: percent used */
                    __('%s%% of your allowance used', 'allaccessible'),
                    number_format_i18n($pv_pct)
                ),
                'tone'   => $pv_pct >= 75 ? 'warn' : 'muted',
                'meter'  => $pv_pct,
            );
        }
        ?>
        <div class="aacb-ov" style="--aacb-ov-accent: <?php echo esc_attr($accent); ?>;">

          <section class="aacb-ov-hero" aria-label="<?php esc_attr_e('Accessibility status', 'allaccessible'); ?>">
            <div class="aacb-ov-hero__dial"><?php echo aacb_ov_dial($score, $band); // SVG, internally escaped // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
            <div class="aacb-ov-hero__body">
              <p class="aacb-ov-hero__verdict"><?php echo esc_html($verdict); ?></p>
              <p class="aacb-ov-hero__sub">
                <?php echo $sub_html; // pre-escaped segments // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if ($is_live) : ?><span class="aacb-ov-hero__live"><i></i><?php esc_html_e('Live · updates nightly', 'allaccessible'); ?></span><?php endif; ?>
              </p>
              <?php if ($caveat_html !== '') : ?>
                <p class="aacb-ov-hero__caveat"><?php echo $caveat_html; // pre-escaped // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
              <?php endif; ?>
              <div class="aacb-ov-hero__cta">
                <?php if ($needs_scan && class_exists('AllAccessible_ScanTriggerPanel')) : ?>
                  <button type="button" class="aacx-v2__btn aacx-v2__btn--primary aacb-ov-hero__scan"><?php echo $score === null ? esc_html__('Scan my site', 'allaccessible') : esc_html__('Scan all pages now', 'allaccessible'); ?></button>
                <?php endif; ?>
                <?php if ($preview_url) : ?>
                  <a href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener" class="aacx-v2__btn aacx-v2__btn--secondary"><?php esc_html_e('Preview widget', 'allaccessible'); ?></a>
                <?php endif; ?>
              </div>
            </div>

            <?php if ($has_cadence) : ?>
              <div class="aacb-ov-hero__cadence" aria-label="<?php esc_attr_e('Scan schedule', 'allaccessible'); ?>">
                <div class="aacb-ov-hero__cadence-label">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>
                  </svg>
                  <?php echo esc_html($cad_header); ?>
                  <?php echo aacb_info_tip(__('How often AllAccessible automatically scans your whole site behind the scenes for a deep accessibility analysis. You can also run on-demand scans of individual pages anytime — from the WordPress page editor, or on the front end while logged in.', 'allaccessible')); ?>
                </div>
                <?php if ($cad_freq !== '') : ?>
                  <div class="aacb-ov-hero__cadence-row"><span><?php esc_html_e('Frequency', 'allaccessible'); ?></span><b><?php echo esc_html($cad_freq); ?></b></div>
                <?php endif; ?>
                <?php if ($cad_last !== '') : ?>
                  <div class="aacb-ov-hero__cadence-row"><span><?php esc_html_e('Last', 'allaccessible'); ?></span><b><?php echo esc_html($cad_last); ?></b></div>
                <?php endif; ?>
                <?php if ($cad_next !== '') : ?>
                  <div class="aacb-ov-hero__cadence-row"><span><?php esc_html_e('Next', 'allaccessible'); ?></span><b<?php echo $overdue ? ' class="aacb-overdue"' : ''; ?>><?php echo esc_html($cad_next); ?></b></div>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </section>

          <?php if ($needs_scan && class_exists('AllAccessible_ScanTriggerPanel')) : ?>
            <div id="aacb-scan-panel" style="scroll-margin-top:var(--aacx-space-8);">
              <?php
              AllAccessible_ScanTriggerPanel::render(array(
                  'context'     => 'settings',
                  'compact'     => true,
                  'heading'        => $score === null ? __('Run your first scan', 'allaccessible') : __('Scan all pages', 'allaccessible'),
                  'description'    => __('AllAccessible agents find every published page on your site and check each one. It takes a few minutes and runs in the background.', 'allaccessible'),
                  'hide_schedule'  => $has_cadence,
                  'button_variant' => 'secondary',
              ));
              AllAccessible_ScanTriggerPanel::enqueue_inline_script();
              ?>
            </div>
            <script>
            (function () {
              // Hero "Scan" = the panel's own start button, one click.
              var b = document.querySelector('.aacb-ov-hero__scan'); if (!b) return;
              b.addEventListener('click', function () {
                var s = document.querySelector('#aacb-scan-panel .aacb-scan-start');
                if (s && !s.disabled) { s.click(); }
                var p = document.getElementById('aacb-scan-panel'); if (p) { p.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
              });
            })();
            </script>
          <?php endif; ?>

          <?php if ($act_text !== '') : ?>
          <div class="aacb-ov-action <?php echo esc_attr($act_class); ?>" role="status">
            <span class="aacb-ov-action__text">
              <span class="aacb-ov-action__icon" aria-hidden="true"><?php echo esc_html($act_icon); ?></span>
              <span><?php echo $act_text; // pre-escaped // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
            </span>
            <?php if ($act_btn) : ?><span><?php echo $act_btn; // pre-built, escaped // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php endif; ?>
          </div>
          <?php endif; ?>

          <div class="aacb-tiles" aria-label="<?php esc_attr_e('This month at a glance', 'allaccessible'); ?>">
            <?php foreach ($tiles as $t) : ?>
              <div class="aacb-tile">
                <span class="aacb-tile__label"><?php echo esc_html($t['label']); ?></span>
                <span class="aacb-tile__value"><?php echo esc_html($t['value']); ?><?php if ($t['unit'] !== '') : ?> <span class="aacb-tile__unit"><?php echo esc_html($t['unit']); ?></span><?php endif; ?></span>
                <?php if (isset($t['meter'])) : ?>
                  <div class="aacb-meter" role="img" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: percent */ __('%s percent of monthly pageview allowance used', 'allaccessible'), number_format_i18n($t['meter']))); ?>"><span class="aacb-meter__fill<?php echo $t['meter'] >= 75 ? ' aacb-meter__fill--warn' : ''; ?>" style="width:<?php echo (int) $t['meter']; ?>%;"></span></div>
                <?php endif; ?>
                <span class="aacb-tile__status aacb-tile__status--<?php echo esc_attr($t['tone']); ?>"><?php echo esc_html($t['status']); ?></span>
              </div>
            <?php endforeach; ?>
          </div>

        </div>
        <?php
    }
}
