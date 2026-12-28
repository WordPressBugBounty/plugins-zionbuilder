<?php

namespace ZionBuilder\Options\Schemas;

use ZionBuilder\Options\BaseSchema;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Video
 *
 * The video background option fields now live in JS (src/common/composables/schemas/video.ts). Extend them with the
 * `zionbuilder/schema/video_options` JS filter. This class is kept so older code that calls it keeps working.
 *
 * @deprecated 3.6.18
 *
 * @package ZionBuilder\Options\Schemas
 */
class Video extends BaseSchema {
	/**
	 * @deprecated 3.6.18
	 *
	 * @return array
	 */
	public static function get_schema() {
		_deprecated_function( __METHOD__, '3.6.18', 'the zionbuilder/schema/video_options JS filter' );

		return [];
	}

	/**
	 * Warns when code still hooks the old PHP action, which no longer fires
	 *
	 * @deprecated 3.6.18
	 *
	 * @return void
	 */
	public static function maybe_warn_deprecated_hook() {
		if ( has_action( 'zionbuilder/schema/video_options' ) ) {
			_deprecated_hook( 'zionbuilder/schema/video_options', '3.6.18', 'the zionbuilder/schema/video_options JS filter (window.zb.hooks.addFilter)' );
		}
	}
}
