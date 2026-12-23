<?php
/**
 * Form rendering utilities for admin screens.
 *
 * @package PhotoCompetitionManager\Admin\Traits
 */

namespace PhotoCompetitionManager\Admin\Traits;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Support\Competition_Settings;

use function PhotoCompetitionManager\Support\render_template;

/**
 * Provides form input helper methods for admin controllers.
 *
 * @since 0.1.0
 */
trait Form_Rendering {

	/**
	 * Retrieve a POST value as an unslashed string.
	 *
	 * @param  string $key      POST key.
	 * @param  string $fallback Fallback value if key not present.
	 * @return string
	 */
	private function get_post_string( string $key, string $fallback = '' ): string {
		if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonces validated in calling context.
			return (string) wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Nonces validated in calling context.
		}

		return $fallback;
	}

	/**
	 * Retrieve a POST value as an unslashed array.
	 *
	 * @param  string $key POST key.
	 * @return array
	 */
	private function get_post_array( string $key ): array {
		// phpcs:ignore -- Nonces verified before calling this helper.
		if ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonces validated in calling context.
			$value = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Nonces validated in calling context.
			return is_array( $value ) ? $value : array();
		}

		return array();
	}

	/**
	 * Enqueue the script that adds and removes category and grade rows and
	 * animates the progress meter previews.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	private function enqueue_category_grade_script(): void {
		wp_enqueue_script(
			'photo-comp-admin-category-grade',
			PHOTO_COMPETITION_MANAGER_URL . 'assets/js/admin-category-grade.js',
			array(),
			PHOTO_COMPETITION_MANAGER_VERSION,
			true
		);

		wp_localize_script(
			'photo-comp-admin-category-grade',
			'photoCompCategoryGrade',
			array(
				'labelText'       => __( 'Label', 'photo-competition-manager' ),
				'slugText'        => __( 'Slug', 'photo-competition-manager' ),
				'uploadQuotaText' => __( 'Upload Quota', 'photo-competition-manager' ),
				'removeText'      => __( 'Remove', 'photo-competition-manager' ),
				'quotaAttributes' => Competition_Settings::number_attributes( 'categories' )['quota'],
			)
		);
	}

	/**
	 * Enqueue the script that edits the list of awards on the type and
	 * competition settings forms.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	private function enqueue_award_list_script(): void {
		wp_enqueue_script( 'photo-comp-admin-award-list', PHOTO_COMPETITION_MANAGER_URL . 'assets/js/admin-award-list.js', array(), PHOTO_COMPETITION_MANAGER_VERSION, true );
	}

	/**
	 * Enqueue the script that asks before a link or button marked for it goes ahead.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	private function enqueue_confirm_script(): void {
		wp_enqueue_script( 'photo-comp-admin-confirm', PHOTO_COMPETITION_MANAGER_URL . 'assets/js/admin-confirm.js', array(), PHOTO_COMPETITION_MANAGER_VERSION, true );
	}

	/**
	 * Render the "Judges score live" setting.
	 *
	 * @since 0.8.0
	 *
	 * @param bool $live   Whether it's on.
	 * @param bool $locked Whether voting has started, so it can't change.
	 * @return string
	 */
	private function render_live_judging_field( bool $live, bool $locked = false ): string {
		return $this->render_judges_only_field(
			array(
				'name'        => 'live_judging',
				'checked'     => $live,
				'locked'      => $locked,
				'label'       => __( 'Judges score live', 'photo-competition-manager' ),
				'description' => __( 'For judging in front of an audience. Each judge\'s phone shows the image on screen, and the slideshow waits until every judge has scored it, then shows its total score. Off, judges score each category at their own pace. It can\'t be combined with several categories taking votes at once, or with judges writing critiques.', 'photo-competition-manager' ),
				'locked_note' => __( 'Voting has started, so this can\'t change until the competition is reset.', 'photo-competition-manager' ),
			)
		);
	}

	/**
	 * Render the "Judges write critiques" setting.
	 *
	 * @since 0.8.0
	 *
	 * @param bool $critiques Whether it's on.
	 * @param bool $locked    Whether voting has started or there are votes, so it can't change.
	 * @return string
	 */
	private function render_written_critiques_field( bool $critiques, bool $locked = false ): string {
		return $this->render_judges_only_field(
			array(
				'name'        => 'written_critiques',
				'checked'     => $critiques,
				'locked'      => $locked,
				'label'       => __( 'Judges write critiques', 'photo-competition-manager' ),
				'description' => __( 'Each judge can write about an image while scoring it. The entrant reads it with their results, and the Critique slideshow shows it beside the image. Neither says who wrote it. It can\'t be combined with judges scoring live.', 'photo-competition-manager' ),
				'locked_note' => __( 'Voting has started or there are votes, so this can\'t change until the competition is reset and its votes are cleared.', 'photo-competition-manager' ),
			)
		);
	}

	/**
	 * Render a checkbox for a setting that only applies to judges, with the
	 * script that shows it only while judges score.
	 *
	 * @since 0.8.0
	 *
	 * @param array{name: string, checked: bool, locked: bool, label: string, description: string, locked_note: string} $field See the template.
	 * @return string
	 */
	private function render_judges_only_field( array $field ): string {
		wp_enqueue_script( 'photo-comp-admin-judges-only-fields', PHOTO_COMPETITION_MANAGER_URL . 'assets/js/admin-judges-only-fields.js', array(), PHOTO_COMPETITION_MANAGER_VERSION, true );

		return $this->render_template( 'admin/shared/judges-only-field.php', $field );
	}

	/**
	 * Types screen URL.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, string|int> $args Extra query arguments.
	 * @return string
	 */
	private function types_url( array $args = array() ): string {
		return add_query_arg(
			array_merge( array( 'page' => 'photo-competition-manager-types' ), $args ),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Dashboard URL.
	 *
	 * @return string
	 */
	private function dashboard_url(): string {
		return add_query_arg(
			array(
				'page' => 'photo-competition-manager',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * The nonced Close or Reopen Uploads link. It carries what it means, so a
	 * double click or a stale tab can't do the opposite.
	 *
	 * @since 0.8.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param bool   $uploads_closed Whether uploads are closed now, so the link reopens them.
	 * @param string $ref_page       Page to return to ('voting', 'members'), or '' for the dashboard.
	 * @return string
	 */
	private function toggle_uploads_url( int $competition_id, bool $uploads_closed, string $ref_page = '' ): string {
		$args = array(
			'page'        => 'photo-competition-manager',
			'action'      => 'toggle_uploads',
			'competition' => $competition_id,
			'uploads'     => $uploads_closed ? 'reopen' : 'close',
		);
		if ( '' !== $ref_page ) {
			$args['ref_page'] = $ref_page;
		}

		return wp_nonce_url(
			add_query_arg( $args, admin_url( 'admin.php' ) ),
			'photo_competition_toggle_uploads_' . $competition_id
		);
	}

	/**
	 * Settings screen URL.
	 *
	 * @since 0.4.0
	 *
	 * @return string
	 */
	private function settings_url(): string {
		return add_query_arg(
			array(
				'page' => 'photo-competition-manager-settings',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Judges screen URL.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, string|int> $args Extra query arguments.
	 * @return string
	 */
	private function judges_url( array $args = array() ): string {
		return add_query_arg(
			array_merge( array( 'page' => 'photo-competition-manager-judges' ), $args ),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Competition edit screen URL.
	 *
	 * @since 0.3.0
	 *
	 * @param int $competition_id Competition ID.
	 * @return string
	 */
	private function edit_url( int $competition_id ): string {
		return add_query_arg(
			array(
				'page'        => 'photo-competition-manager',
				'action'      => 'edit',
				'competition' => $competition_id,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * A competition's edit screen URL, on a tab.
	 *
	 * @since 0.4.0
	 * @since 0.8.0 Shared by every screen.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $tab            Tab slug.
	 * @return string
	 */
	private function tab_url( int $competition_id, string $tab ): string {
		return add_query_arg( 'tab', $tab, $this->edit_url( $competition_id ) );
	}

	/**
	 * The Judges section of a competition's settings tab, where judges are
	 * assigned and Last sent shows each link's email.
	 *
	 * @since 0.4.0
	 * @since 0.5.0 Shared by every screen, for the "needs judges" warning.
	 *
	 * @param int $competition_id Competition ID.
	 * @return string
	 */
	private function judges_section_url( int $competition_id ): string {
		return $this->tab_url( $competition_id, 'settings' ) . '#photo-comp-judges';
	}

	/**
	 * Warning naming each judged competition that hasn't closed and has no
	 * judges, with a link to where they're assigned.
	 *
	 * @since 0.5.0
	 *
	 * @return string Rendered HTML, or an empty string when none needs judges.
	 */
	private function render_judges_needed_notice(): string {
		$competitions = ( new \PhotoCompetitionManager\Service\Judge_Assignments() )->competitions_needing_judges();
		if ( empty( $competitions ) ) {
			return '';
		}

		$labels = new \PhotoCompetitionManager\Service\Competition_Labels();
		$rows   = array();
		foreach ( $competitions as $competition ) {
			$rows[] = array(
				'title' => $labels->title_for_everyone( $competition ),
				'url'   => $this->judges_section_url( (int) $competition->id ),
			);
		}

		return $this->render_template( 'admin/notice-judges-needed.php', array( 'competitions' => $rows ) );
	}

	/**
	 * Warning shown when more than one competition is open.
	 *
	 * @since 0.3.0
	 *
	 * @param object[] $open_competitions Open competitions.
	 * @param bool     $show_link         Whether to link to the Competitions page.
	 * @return string Rendered HTML, or an empty string when at most one is open.
	 */
	private function render_multiple_open_notice( array $open_competitions, bool $show_link ): string {
		if ( count( $open_competitions ) < 2 ) {
			return '';
		}

		return $this->render_template(
			'admin/notice-multiple-open-competitions.php',
			array(
				'titles'    => array_map( array( new \PhotoCompetitionManager\Service\Competition_Labels(), 'title_for_everyone' ), $open_competitions ),
				'show_link' => $show_link,
			)
		);
	}

	/**
	 * Competition selector, with the script that goes to the one chosen.
	 *
	 * @since 0.7.0
	 *
	 * @param array<int, object>    $competitions Competitions to choose from.
	 * @param int                   $selected     ID of the one shown, or 0 for none.
	 * @param callable(int): string $url          Given a competition's ID, its address on the screen.
	 * @return string Rendered HTML.
	 */
	private function render_competition_selector( array $competitions, int $selected, callable $url ): string {
		// A script handle with no file, to attach the inline script to.
		wp_register_script( 'photo-comp-competition-select', '', array(), PHOTO_COMPETITION_MANAGER_VERSION, true );
		wp_enqueue_script( 'photo-comp-competition-select' );
		wp_add_inline_script(
			'photo-comp-competition-select',
			"
		document.addEventListener('DOMContentLoaded', function() {
			document.getElementById('competition-select').addEventListener('change', function() {
				if (this.value) {
					window.location.href = this.value;
				}
			});
		});
		"
		);

		$labels  = new \PhotoCompetitionManager\Service\Competition_Labels();
		$options = array();
		foreach ( $competitions as $competition ) {
			$options[] = array(
				'url'      => $url( (int) $competition->id ),
				'selected' => $selected === (int) $competition->id,
				'title'    => $labels->title_for_everyone( $competition ),
			);
		}

		return $this->render_template( 'admin/shared/competition-selector.php', array( 'options' => $options ) );
	}

	/**
	 * Members page URL.
	 *
	 * @param bool $with_settings_updated Whether to add the settings-updated parameter to the URL.
	 *                                    Default is false.
	 * @return string
	 */
	private function members_url( bool $with_settings_updated = false ): string { // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh -- This is a helper method.
		$args = array(
			'page' => 'photo-competition-manager-members',
		);

		if ( $with_settings_updated ) {
			$args['settings-updated'] = '1';
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Redirect with settings errors preserved across the redirect.
	 *
	 * This helper saves any settings errors to a transient before redirecting,
	 * ensuring they display on the destination page after the redirect completes.
	 *
	 * @param string $url Destination URL.
	 * @return never
	 */
	private function redirect_with_settings_errors( string $url ): void {
		set_transient( 'settings_errors', get_settings_errors(), 30 );

		// Ensure the URL includes the settings-updated parameter.
		$url = add_query_arg( 'settings-updated', '1', $url );

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Keep what the current user typed into a refused form, so the form the
	 * redirect lands on shows it again instead of the saved values.
	 *
	 * @since 0.8.0
	 *
	 * @param string               $name   Which kind of form, e.g. 'type' or 'competition'.
	 * @param string               $form   Which form of that kind: 'create', or the ID being edited.
	 * @param array<string, mixed> $values What was typed.
	 * @return void
	 */
	private function keep_form_draft( string $name, string $form, array $values ): void {
		set_transient(
			$this->form_draft_key( $name ),
			array(
				'form'   => $form,
				'values' => $values,
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * Take the current user's refused form of a kind, once.
	 *
	 * @since 0.8.0
	 *
	 * @param string $name Which kind of form, as passed to keep_form_draft().
	 * @param string $form Which form of that kind is being shown.
	 * @return array<string, mixed>|null What was typed, or null when that form wasn't refused.
	 */
	private function take_form_draft( string $name, string $form ): ?array {
		$draft = get_transient( $this->form_draft_key( $name ) );

		if ( ! is_array( $draft ) ) {
			return null;
		}

		delete_transient( $this->form_draft_key( $name ) );

		return ( $draft['form'] ?? null ) === $form ? (array) $draft['values'] : null;
	}

	/**
	 * The transient holding the current user's refused form of a kind.
	 *
	 * @since 0.8.0
	 *
	 * @param string $name Which kind of form.
	 * @return string
	 */
	private function form_draft_key( string $name ): string {
		return 'photo_comp_' . $name . '_draft_' . get_current_user_id();
	}

	/**
	 * Queue an outcome as a notice and redirect: its error, or the success message.
	 *
	 * @since 0.4.0
	 * @param string $group   Settings errors group.
	 * @param mixed  $result  Outcome; a WP_Error is an error.
	 * @param string $code    Success notice code.
	 * @param string $message Success message.
	 * @param string $url     Where to go next.
	 * @return never
	 */
	private function notice_and_redirect( string $group, $result, string $code, string $message, string $url ): void {
		if ( is_wp_error( $result ) ) {
			add_settings_error( $group, $result->get_error_code(), $result->get_error_message(), 'error' );
		} else {
			add_settings_error( $group, $code, $message, 'updated' );
		}

		$this->redirect_with_settings_errors( $url );
	}

	/**
	 * Render a template partial to a string through Support\render_template().
	 *
	 * @since 0.3.0
	 * @param string $relative Relative partial path under src/templates/.
	 * @param array  $data     View data available to the partial as $data.
	 * @return string Rendered HTML.
	 */
	protected function render_template( string $relative, array $data = array() ): string {
		return render_template( $relative, $data );
	}

	/**
	 * One category row, shared by the type and competition settings forms.
	 *
	 * @since 0.5.0
	 * @param int                  $index    Row index.
	 * @param array<string, mixed> $category Category: label, slug and quota.
	 * @return string
	 */
	protected function render_category_field( int $index, array $category ): string {
		return $this->render_template(
			'admin/shared/category-field.php',
			array(
				'index'            => $index,
				'label'            => $category['label'],
				'slug'             => $category['slug'],
				'quota'            => $category['quota'],
				'quota_attributes' => Competition_Settings::number_attributes( 'categories' )['quota'],
			)
		);
	}

	/**
	 * The list of awards, shared by the type and competition settings forms.
	 *
	 * @since 0.7.0
	 * @param array<string, mixed> $settings Settings, for Competition_Settings::awards().
	 * @param true|\WP_Error       $allowed  Whether awards can be added and removed, from Competition_Workflow::can_add_or_remove_awards().
	 * @return string
	 */
	protected function render_award_list( array $settings, $allowed = true ): string {
		return $this->render_template(
			'admin/shared/award-list.php',
			array(
				'awards' => Competition_Settings::awards( $settings ),
				'locked' => is_wp_error( $allowed ) ? $allowed->get_error_message() : '',
			)
		);
	}

	/**
	 * The upload constraint fields, shared by the type and competition settings forms.
	 *
	 * @since 0.5.0
	 * @param array<string, mixed> $upload Upload constraints.
	 * @return string
	 */
	protected function render_upload_fields( array $upload ): string {
		return $this->render_template(
			'admin/shared/upload-constraint-fields.php',
			$upload + array( 'attributes' => Competition_Settings::number_attributes( 'upload' ) )
		);
	}
}
