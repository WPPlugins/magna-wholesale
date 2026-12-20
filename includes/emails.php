<?php
/**
 * Emails. Uses the WooCommerce email look. Store-started emails (approved, declined, needs info) can be
 * held during quiet hours (10 PM to 9 AM site time) and sent at 9 AM. Replies to an applicant's own
 * submission are sent right away.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_action( 'magna_wh_send_held', 'magna_wh_send_held' );

/**
 * Is it quiet hours now (site time)?
 *
 * @param int|null $ts Timestamp (default now).
 * @return bool
 */
function magna_wh_is_quiet_hours( $ts = null ) {
	$ts   = null === $ts ? time() : (int) $ts;
	$hour = (int) wp_date( 'G', $ts );
	/**
	 * Filters whether it is quiet hours (10 PM to 9 AM site time by default).
	 *
	 * @param bool $quiet Quiet.
	 * @param int  $ts    Timestamp.
	 */
	return (bool) apply_filters( 'magna_wh_is_quiet_hours', $hour >= 22 || $hour < 9, $ts );
}

/**
 * Next 9 AM site time after $ts.
 *
 * @param int $ts Timestamp.
 * @return int
 */
function magna_wh_next_morning( $ts ) {
	$tz = wp_timezone();
	$d  = new DateTime( '@' . (int) $ts );
	$d->setTimezone( $tz );
	if ( (int) $d->format( 'G' ) >= 9 ) {
		$d->modify( '+1 day' );
	}
	$d->setTime( 9, 0, 0 );
	return $d->getTimestamp();
}

/**
 * Send (or hold) an email.
 *
 * @param string $to      Recipient.
 * @param string $subject Subject.
 * @param string $heading Heading.
 * @param string $body    Body HTML (already escaped).
 * @param bool   $holdable May be held during quiet hours.
 * @return bool True when sent or queued.
 */
function magna_wh_mail( $to, $subject, $heading, $body, $holdable = false ) {
	if ( ! is_email( $to ) ) {
		return false;
	}
	if ( $holdable && magna_wh_opt( 'quiet_hours', 1 ) && magna_wh_is_quiet_hours() ) {
		$queue   = get_option( 'magna_wh_mail_queue', array() );
		$queue   = is_array( $queue ) ? $queue : array();
		$queue[] = compact( 'to', 'subject', 'heading', 'body' );
		update_option( 'magna_wh_mail_queue', $queue, false );
		$when = magna_wh_next_morning( time() );
		if ( ! wp_next_scheduled( 'magna_wh_send_held' ) ) {
			wp_schedule_single_event( $when, 'magna_wh_send_held' );
		}
		return true;
	}
	return magna_wh_mail_now( $to, $subject, $heading, $body );
}

/**
 * Send now with the WooCommerce email wrapper.
 *
 * @param string $to      Recipient.
 * @param string $subject Subject.
 * @param string $heading Heading.
 * @param string $body    Body HTML.
 * @return bool
 */
function magna_wh_mail_now( $to, $subject, $heading, $body ) {
	$mailer  = WC()->mailer();
	$message = $mailer->wrap_message( $heading, $body );
	return (bool) $mailer->send( $to, $subject, $message, array( 'Content-Type: text/html; charset=UTF-8' ) );
}

/**
 * Cron: send held emails.
 */
function magna_wh_send_held() {
	$queue = get_option( 'magna_wh_mail_queue', array() );
	delete_option( 'magna_wh_mail_queue' );
	foreach ( (array) $queue as $m ) {
		if ( isset( $m['to'], $m['subject'], $m['heading'], $m['body'] ) ) {
			magna_wh_mail_now( $m['to'], $m['subject'], $m['heading'], $m['body'] );
		}
	}
}

/**
 * Paragraph helper.
 *
 * @param string $text Plain text.
 * @return string
 */
function magna_wh_p( $text ) {
	return '<p>' . esc_html( $text ) . '</p>';
}

/**
 * Button helper for emails.
 *
 * @param string $url  URL.
 * @param string $text Label.
 * @return string
 */
function magna_wh_email_button( $url, $text ) {
	return '<p style="margin:24px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:12px 22px;border-radius:999px;background:#2B59FF;color:#ffffff;text-decoration:none;font-weight:600">' . esc_html( $text ) . '</a></p>';
}

/**
 * Store name.
 *
 * @return string
 */
function magna_wh_store_name() {
	return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}
