<?php

declare(strict_types=1);

namespace MaterielsWP\Service;

defined( 'ABSPATH' ) || exit;

final class Photo {
	public static function crop( array $upload, array $input ): string|\WP_Error {
		$file = $upload['tmp_name'] ?? null;
		if ( UPLOAD_ERR_OK !== $upload['error'] || ! is_string( $file ) || ! is_uploaded_file( $file ) ) {
			return self::invalid( __( 'Le téléversement de la photo a échoué.', 'materiels-wp' ) );
		}
		if ( filesize( $file ) > wp_max_upload_size() ) {
			return self::invalid( __( 'La photo dépasse la taille maximale autorisée.', 'materiels-wp' ) );
		}
		$size = wp_getimagesize( $file );
		if ( ! $size || ! in_array( $size['mime'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) || $size[0] * $size[1] > 32000000 ) {
			return self::invalid( __( 'Choisissez une image JPEG, PNG ou WebP de 32 mégapixels au maximum.', 'materiels-wp' ) );
		}

		$x = self::crop_value( $input['photo_x'] ?? '50', 0, 100 );
		$y = self::crop_value( $input['photo_y'] ?? '50', 0, 100 );
		$zoom = self::crop_value( $input['photo_zoom'] ?? '100', 100, 300 );
		if ( false === $x || false === $y || false === $zoom ) {
			return self::invalid( __( 'Le recadrage de la photo est invalide.', 'materiels-wp' ) );
		}

		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) || is_wp_error( $editor->maybe_exif_rotate() ) ) {
			return self::processing_error();
		}
		$size = $editor->get_size();
		$units = max( 1, (int) floor( min( $size['width'] / 4, $size['height'] / 3 ) * 100 / $zoom ) );
		$width = $units * 4;
		$height = $units * 3;
		if ( $width > $size['width'] || $height > $size['height'] ) {
			return self::invalid( __( 'La photo doit mesurer au moins 4 × 3 pixels.', 'materiels-wp' ) );
		}

		$target = min( $units, 160 );
		$result = $editor->crop(
			(int) round( ( $size['width'] - $width ) * $x / 100 ),
			(int) round( ( $size['height'] - $height ) * $y / 100 ),
			$width,
			$height,
			$target * 4,
			$target * 3
		);
		if ( is_wp_error( $result ) ) {
			return self::processing_error();
		}

		$temp = wp_tempnam( 'materiels-photo.jpg' );
		if ( ! $temp ) {
			return self::processing_error();
		}
		$path = $temp . '.jpg';
		try {
			$saved = $editor->save( $path, 'image/jpeg' );
			$photo = is_wp_error( $saved ) ? false : file_get_contents( $saved['path'] );
			return $photo ?: self::processing_error();
		} finally {
			wp_delete_file( $temp );
			wp_delete_file( $path );
		}
	}

	private static function crop_value( mixed $value, int $min, int $max ): int|false {
		return filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => $min, 'max_range' => $max ) ) );
	}

	private static function invalid( string $message ): \WP_Error {
		return new \WP_Error( 'materiels_wp_invalid_photo', $message, array( 'status' => 400 ) );
	}

	private static function processing_error(): \WP_Error {
		return self::invalid( __( 'Impossible de traiter cette photo.', 'materiels-wp' ) );
	}
}
