<?php

declare(strict_types=1);

namespace MaterielsWP\Security;

defined( 'ABSPATH' ) || exit;

final class PrivateResponse {
	public const CACHE_CONTROL = 'private, no-store, no-cache, must-revalidate, max-age=0';

	public static function prevent_page_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Cache-Control: ' . self::CACHE_CONTROL );
		}
	}
}
