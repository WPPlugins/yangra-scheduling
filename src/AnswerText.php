<?php
/**
 * Answers to custom fields as people read them.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling;

use DateTimeImmutable;
use DateTimeZone;
use Yangra\Scheduling\Booking\Answer;
use Yangra\Scheduling\Booking\CustomField;

defined( 'ABSPATH' ) || exit;

/**
 * Formats a stored answer for the booking detail view, emails and the personal-data export: a checkbox as Yes or
 * No, a date in the site's date format, anything else as entered.
 */
final class AnswerText {

	/**
	 * One answer as text.
	 *
	 * @param Answer $answer Answer.
	 * @return string
	 */
	public static function of( Answer $answer ): string {
		if ( CustomField::CHECKBOX === $answer->type() ) {
			return Answer::CHECKED === $answer->value() ? __( 'Yes', 'yangra-scheduling' ) : __( 'No', 'yangra-scheduling' );
		}

		if ( CustomField::DATE === $answer->type() ) {
			$utc  = new DateTimeZone( 'UTC' );
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $answer->value(), $utc );

			if ( false !== $date ) {
				return (string) wp_date( (string) get_option( 'date_format' ), $date->getTimestamp(), $utc );
			}
		}

		return $answer->value();
	}

	/**
	 * Every answer as `[ label, text ]` pairs, in order.
	 *
	 * @param array<int, Answer> $answers Answers.
	 * @return list<array{0: string, 1: string}>
	 */
	public static function pairs( array $answers ): array {
		return array_map(
			static function ( Answer $answer ): array {
				return array( $answer->label(), self::of( $answer ) );
			},
			$answers
		);
	}
}
