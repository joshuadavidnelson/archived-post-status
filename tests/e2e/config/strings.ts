/**
 * User-facing strings read from the plugin, so a wording change cannot desync
 * the specs.
 *
 * @see tests/e2e/fixtures/aps-test-api.php
 */

/**
 * External dependencies
 */
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

export interface PluginStrings {
	read_only_message: string;
	archive_row_action: string;
	unarchive_row_action: string;
	archived_column_label: string;
	system_attribution: string;
	unknown_attribution: string;
	attribution_template: string;
	undo_label: string;
	archived_notice_one: string;
	archived_notice_many: string;
	unarchived_notice_one: string;
	unarchived_notice_many: string;
	skipped_locked_one: string;
	skipped_denied_one: string;
	skipped_wrong_status_one: string;
	skipped_mixed_three: string;
}

let cached: PluginStrings | null = null;

export async function pluginStrings(
	requestUtils: RequestUtils
): Promise< PluginStrings > {
	if ( ! cached ) {
		const fetched = await requestUtils.rest< PluginStrings >( {
			path: '/aps-test/v1/strings',
		} );

		// An empty string would make every `toContainText()` pass.
		for ( const [ key, value ] of Object.entries( fetched ) ) {
			if ( ! value ) {
				throw new Error(
					`aps-test/v1/strings returned an empty value for "${ key }".`
				);
			}
		}

		cached = fetched;
	}

	return cached;
}
