<?php
/**
 * AllAccessible — review nudge.
 */

if (!defined('ABSPATH')) { exit; }

final class AllAccessible_ReviewNudge {

    const OPTION         = 'aacb_review_nudge';
    const FIRST_SEEN_OPT = 'aacb_first_activated_at';
    const REVIEW_URL     = 'https://wordpress.org/support/plugin/allaccessible/reviews/#new-post';
    const FEEDBACK_URL   = 'https://www.allaccessible.org/feedback';
    const MIN_AGE_DAYS   = 14;
    const SNOOZE_DAYS    = 30;
    const AJAX_ACTION    = 'aacb_review_nudge_action';
    const MOMENT_OPT     = 'aacb_review_moment'; // ['kind'=>..., 'at'=>ts] of the first "it worked" moment

    public static function register() {
        add_action('admin_init', array(__CLASS__, 'stamp_first_seen'));
        // Rendered inline on the Overview only (SettingsPage calls
        // render_inline()). It used to hook admin_notices and appear on every
        // other AllAccessible screen, the Plugins list and the Dashboard.
        add_action('wp_ajax_' . self::AJAX_ACTION, array(__CLASS__, 'ajax_handle'));
    }

    public static function stamp_first_seen() {
        if (!get_option(self::FIRST_SEEN_OPT)) {
            update_option(self::FIRST_SEEN_OPT, time(), false);
        }
    }

    /**
     * Record the first moment the plugin visibly did something for this site
     * (first approved fix applied, first scan that returned a score). The
     * nudge then shows on the next Overview visit regardless of install
     * age. Stamped once; later calls are no-ops.
     */
    public static function mark_moment(string $kind): void {
        if (get_option(self::MOMENT_OPT)) return;
        update_option(self::MOMENT_OPT, array('kind' => sanitize_key($kind), 'at' => time()), false);
    }

    /** Per-user state. The older site-wide option is still honored for "done". */
    private static function user_state(): array {
        $state = get_user_meta(get_current_user_id(), self::OPTION, true);
        return is_array($state) ? $state : array();
    }

    /**
     * Pure visibility rule (no WordPress calls) so it can be unit-tested.
     *
     * @param array $ctx can_manage(bool), user_state(array), site_state(array),
     *                   moment_at(int), first_seen(int), now(int)
     */
    public static function evaluate(array $ctx): bool {
        if (empty($ctx['can_manage'])) return false;
        $site = isset($ctx['site_state']) && is_array($ctx['site_state']) ? $ctx['site_state'] : array();
        if (!empty($site['done'])) return false;
        $user = isset($ctx['user_state']) && is_array($ctx['user_state']) ? $ctx['user_state'] : array();
        $now  = isset($ctx['now']) ? (int) $ctx['now'] : time();
        if (!empty($user['done'])) return false;
        if (!empty($user['snooze_until']) && $now < (int) $user['snooze_until']) return false;

        // Age gate, unless the plugin has already delivered a visible win
        // (first approved fix / first scored scan); then ask right away.
        if (empty($ctx['moment_at'])) {
            $first = isset($ctx['first_seen']) ? (int) $ctx['first_seen'] : 0;
            if ($first === 0) return false; // not stamped yet
            if ($now - $first < self::MIN_AGE_DAYS * DAY_IN_SECONDS) return false;
        }
        return true;
    }

    /**
     * Pure state transition for an answer. Any answer ends the nudge for
     * this user except the first "Maybe later", which snoozes once.
     */
    public static function next_state(array $state, string $act, int $now): array {
        switch ($act) {
            case 'sentiment': // Great / Could be better: answered. The follow-up step still shows on this view.
            case 'review':    // clicked the wp.org review link
            case 'done':      // "I already did"
            case 'feedback':  // sent the inline feedback
            case 'close':     // the × button
                $state['done'] = true;
                break;
            case 'snooze':    // "Maybe later": once, then done
                if (!empty($state['snoozed_once'])) {
                    $state['done'] = true;
                } else {
                    $state['snoozed_once'] = true;
                    $state['snooze_until'] = $now + self::SNOOZE_DAYS * DAY_IN_SECONDS;
                }
                break;
        }
        return $state;
    }

    /**
     * Should the nudge show right now?
     */
    private static function should_show(): bool {
        if (!current_user_can('manage_options')) return false;
        $moment = get_option(self::MOMENT_OPT);
        return self::evaluate(array(
            'can_manage' => true,
            'site_state' => (array) get_option(self::OPTION, array()),
            'user_state' => self::user_state(),
            'moment_at'  => is_array($moment) ? (int) ($moment['at'] ?? 0) : 0,
            'first_seen' => (int) get_option(self::FIRST_SEEN_OPT, 0),
            'now'        => time(),
        ));
    }

    /** Overview card, printed by SettingsPage right under the page header. */
    public static function render_inline() {
        if (!self::should_show()) return;

        $nonce = wp_create_nonce(self::AJAX_ACTION);
        $ajax  = admin_url('admin-ajax.php');
        ?>
        <div class="aacx-v2__card aacb-review-nudge" role="region"
             aria-label="<?php esc_attr_e('How\'s your experience with AllAccessible so far?', 'allaccessible'); ?>"
             data-nonce="<?php echo esc_attr($nonce); ?>"
             data-ajax="<?php echo esc_url($ajax); ?>"
             data-review-url="<?php echo esc_url(self::REVIEW_URL); ?>">

            <button type="button" class="aacb-review-nudge__close" aria-label="<?php esc_attr_e('Close', 'allaccessible'); ?>">×</button>

            <div class="aacb-nudge-step" data-step="sentiment">
                <p class="aacb-review-nudge__title">
                    <strong><?php esc_html_e('How\'s your experience with AllAccessible so far?', 'allaccessible'); ?></strong>
                </p>
                <p class="aacb-review-nudge__actions">
                    <button type="button" class="aacx-v2__btn aacx-v2__btn--primary aacx-v2__btn--sm aacb-nudge-sentiment" data-sentiment="good">
                        <?php esc_html_e('Great 😊', 'allaccessible'); ?>
                    </button>
                    <button type="button" class="aacx-v2__btn aacx-v2__btn--secondary aacx-v2__btn--sm aacb-nudge-sentiment" data-sentiment="bad">
                        <?php esc_html_e('Could be better', 'allaccessible'); ?>
                    </button>
                    <button type="button" class="aacx-v2__btn aacx-v2__btn--ghost aacx-v2__btn--sm aacb-nudge-snooze">
                        <?php esc_html_e('Maybe later', 'allaccessible'); ?>
                    </button>
                </p>
            </div>

            <!-- STEP 2A: happy → review CTA -->
            <div class="aacb-nudge-step" data-step="happy" hidden>
                <p class="aacb-review-nudge__title">
                    <strong><?php esc_html_e('That\'s wonderful to hear!', 'allaccessible'); ?></strong>
                    <?php esc_html_e('A quick review on WordPress.org helps other site owners find us — it takes about 30 seconds and means a lot.', 'allaccessible'); ?>
                </p>
                <p class="aacb-review-nudge__actions">
                    <a href="<?php echo esc_url(self::REVIEW_URL); ?>" target="_blank" rel="noopener"
                       class="aacx-v2__btn aacx-v2__btn--primary aacx-v2__btn--sm aacb-nudge-review">
                        <?php esc_html_e('Leave a review', 'allaccessible'); ?> ★
                    </a>
                    <button type="button" class="aacx-v2__btn aacx-v2__btn--secondary aacx-v2__btn--sm aacb-nudge-already">
                        <?php esc_html_e('I already did', 'allaccessible'); ?>
                    </button>
                </p>
            </div>

            <!-- STEP 2B: unhappy → inline feedback form (no navigation) -->
            <div class="aacb-nudge-step" data-step="unhappy" hidden>
                <p class="aacb-review-nudge__title">
                    <strong><?php esc_html_e('Sorry to hear that — we\'d like to make it right.', 'allaccessible'); ?></strong>
                    <?php esc_html_e('Tell us what\'s not working and we\'ll follow up. This goes straight to our team.', 'allaccessible'); ?>
                </p>
                <p style="margin:0.5em 0;">
                    <textarea class="aacb-nudge-comment" rows="3" style="width:100%;max-width:560px;"
                              aria-label="<?php esc_attr_e('What could be better?', 'allaccessible'); ?>"
                              placeholder="<?php esc_attr_e('What could be better?', 'allaccessible'); ?>"></textarea>
                </p>
                <p class="aacb-review-nudge__actions">
                    <button type="button" class="aacx-v2__btn aacx-v2__btn--primary aacx-v2__btn--sm aacb-nudge-send-feedback">
                        <?php esc_html_e('Send feedback', 'allaccessible'); ?>
                    </button>
                    <a href="<?php echo esc_url(AACB_SUPPORT); ?>" target="_blank" rel="noopener"
                       class="aacx-v2__btn aacx-v2__btn--secondary aacx-v2__btn--sm">
                        <?php esc_html_e('Contact support', 'allaccessible'); ?>
                    </a>
                </p>
            </div>

            <!-- STEP 3: thank-you (shown after feedback sent or already-reviewed) -->
            <div class="aacb-nudge-step" data-step="thanks" hidden>
                <p class="aacb-review-nudge__title">
                    <strong><?php esc_html_e('Thank you — we appreciate you.', 'allaccessible'); ?></strong>
                </p>
            </div>
        </div>
        <script>
        (function(){
            var box = document.querySelector('.aacb-review-nudge');
            if (!box) return;

            function send(payload){
                var fd = new FormData();
                fd.append('action', '<?php echo esc_js(self::AJAX_ACTION); ?>');
                fd.append('_ajax_nonce', box.dataset.nonce);
                Object.keys(payload).forEach(function(k){ fd.append(k, payload[k]); });
                return fetch(box.dataset.ajax, {method:'POST', credentials:'same-origin', keepalive:true, body:fd}).catch(function(){});
            }
            function showStep(name){
                box.querySelectorAll('.aacb-nudge-step').forEach(function(el){
                    el.hidden = (el.dataset.step !== name);
                });
            }
            function hide(){ box.hidden = true; }

            // Step 1: any answer ends the nudge for this user (server marks
            // done); the follow-up step still shows on this view.
            box.querySelectorAll('.aacb-nudge-sentiment').forEach(function(btn){
                btn.addEventListener('click', function(){
                    var s = btn.dataset.sentiment;
                    send({ nudge_act: 'sentiment', sentiment: s });
                    showStep(s === 'good' ? 'happy' : 'unhappy');
                });
            });

            // "Maybe later": snooze 30 days once; a second time ends it.
            var snooze = box.querySelector('.aacb-nudge-snooze');
            if (snooze) snooze.addEventListener('click', function(){
                send({ nudge_act: 'snooze' });
                hide();
            });

            var close = box.querySelector('.aacb-review-nudge__close');
            if (close) close.addEventListener('click', function(){
                send({ nudge_act: 'close' });
                hide();
            });

            // Happy → review link / already did
            var review = box.querySelector('.aacb-nudge-review');
            if (review) review.addEventListener('click', function(){
                send({ nudge_act: 'review' }); // link opens via anchor default
            });
            var already = box.querySelector('.aacb-nudge-already');
            if (already) already.addEventListener('click', function(){
                send({ nudge_act: 'done' });
                showStep('thanks');
                setTimeout(hide, 2500);
            });

            // Unhappy → inline feedback to existing wp-feedback endpoint
            var sendFb = box.querySelector('.aacb-nudge-send-feedback');
            if (sendFb) sendFb.addEventListener('click', function(){
                var ta = box.querySelector('.aacb-nudge-comment');
                var comment = ta ? ta.value.trim() : '';
                sendFb.disabled = true;
                send({ nudge_act: 'feedback', comment: comment }).then(function(){
                    showStep('thanks');
                    setTimeout(hide, 2500);
                });
            });
        })();
        </script>
        <?php
    }

    public static function ajax_handle() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'forbidden'), 403);
        }
        check_ajax_referer(self::AJAX_ACTION);

        $act = isset($_POST['nudge_act']) ? sanitize_key($_POST['nudge_act']) : '';
        if (!in_array($act, array('sentiment', 'review', 'done', 'feedback', 'close', 'snooze'), true)) {
            wp_send_json_error(array('message' => 'unknown action'), 400);
        }

        $user_id = get_current_user_id();
        $state   = self::user_state();
        if ($act === 'sentiment') {
            // Recorded for analytics.
            $state['sentiment']    = sanitize_key($_POST['sentiment'] ?? '');
            $state['sentiment_at'] = time();
            $moment = get_option(self::MOMENT_OPT);
            $state['moment_kind'] = is_array($moment) ? ($moment['kind'] ?? '') : '';
        }
        if ($act === 'feedback') {
            $comment = isset($_POST['comment']) ? sanitize_textarea_field(wp_unslash($_POST['comment'])) : '';
            self::relay_feedback($comment);
        }
        $state = self::next_state($state, $act, time());

        update_user_meta($user_id, self::OPTION, $state);
        wp_send_json_success(array('act' => $act));
    }

    /**
     * Relay review-nudge feedback to the existing AllAccessible feedback
     * endpoint — same one DeactivationSurvey uses, same form shape
     */
    private static function relay_feedback(string $comment) {
        if ($comment === '') return;
        if (!function_exists('wp_remote_post')) return;

        $plugin_data = wp_json_encode(array(
            'version' => defined('AACB_VERSION') ? AACB_VERSION : 'unknown',
            'url'     => get_bloginfo('url'),
        ));

        wp_remote_post('https://app.allaccessible.org/api/wp-feedback', array(
            'body' => array(
                'type'                  => 'review_nudge',
                'reason'                => 'could_be_better',
                'plugin'                => $plugin_data,
                'comment-could_be_better' => $comment,
            ),
            'headers'  => array('Content-Type' => 'application/x-www-form-urlencoded'),
            'timeout'  => 5,
            'blocking' => false,
        ));
    }
}
