<?php
/**
 * MCP Tool: import-media
 *
 * Imports one image from a public URL into the Media Library, so the content and
 * design tools can use its id. Built to be safe with a URL chosen by an AI:
 *
 * - Only http and https, no user name or password in the URL.
 * - Only WordPress's safe HTTP API (`wp_safe_remote_*`): private, loopback and
 *   reserved addresses are refused, also after a redirect (at most 3), so the
 *   site cannot be made to fetch something from its own network.
 * - A size cap (10 MB by default) enforced while downloading, a timeout, and a
 *   cap on the pixel count, so a huge file or image cannot exhaust the server.
 * - Only JPEG, PNG, GIF and WebP, decided from the file's content, never from the
 *   URL or the server's header. SVG is refused (it can carry script).
 * - The file is stored through `media_handle_sideload()` with only those types
 *   allowed, as the current user, who needs `upload_files`; the temporary file is
 *   always removed.
 *
 * The preview only asks the server for the headers (HEAD); nothing is downloaded
 * until the user confirms, and everything is checked again on the real download.
 *
 * @package RoxDynamicCPTFieldsEngine
 */

declare(strict_types=1);

namespace RDCFE\Mcp\Abilities\Content;

use RDCFE\Mcp\Abilities\AbstractWriteAbility;
use WP_Error;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ImportMedia
 */
class ImportMedia extends AbstractWriteAbility {

	use ContentHelpers;

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	protected string $name = 'import-media';

	/**
	 * Needs the Content switch (on top of Edit).
	 *
	 * @var string
	 */
	protected string $switch = 'mcp_content_enable';

	/**
	 * Image types allowed: extension => MIME type.
	 */
	private const TYPES = array(
		'jpg'  => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
	);

	/**
	 * Default largest file, in bytes.
	 */
	private const MAX_BYTES = 10485760;

	/**
	 * Largest image, in pixels (width × height).
	 */
	private const MAX_PIXELS = 40000000;

	/**
	 * Meta key holding the URL an attachment was imported from.
	 */
	public const SOURCE_META = '_rdcfe_source_url';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Import an image from a URL', 'rox-dynamic-cpt-fields-engine' );
	}

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Imports one image (JPEG, PNG, GIF or WebP, at most 10 MB) from a public http(s) URL into the Media Library and returns its id, for a featured image, an image field or a template. The URL must be one the user gave or approved; private and local network addresses are refused. An image already imported from the same URL is not downloaded again. Works in two calls: the first checks the URL and the server\'s headers and returns a preview and a confirm_token, and downloads nothing. Call again with the same arguments plus confirm_token to import.';
	}

	/**
	 * Input properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function properties(): array {
		return array(
			'url'     => array(
				'type'        => 'string',
				'description' => 'Public http or https address of the image.',
			),
			'alt'     => array(
				'type'        => 'string',
				'description' => 'Alternative text, describing the image for screen readers.',
			),
			'title'   => array(
				'type'        => 'string',
				'description' => 'Title in the Media Library. The file name when left out.',
			),
			'post_id' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'Attach the image to this post (optional). It does not become the featured image; use update-post for that.',
			),
		) + $this->token_property();
	}

	/**
	 * Required input.
	 *
	 * @return array<int, string>
	 */
	protected function required(): array {
		return array( 'url' );
	}

	/**
	 * Check the URL and the server's headers.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function plan( array $input ): array|WP_Error {
		$this->content( true );

		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'rdcfe_mcp_forbidden', __( 'You may not upload files.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		$url = self::check_url( trim( (string) $input['url'] ) );

		if ( is_wp_error( $url ) ) {
			return $url;
		}

		$post_id = (int) ( $input['post_id'] ?? 0 );

		if ( $post_id > 0 && ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) ) {
			/* translators: %d: post id */
			return new WP_Error( 'rdcfe_mcp_forbidden', sprintf( __( 'No post %d that you may edit.', 'rox-dynamic-cpt-fields-engine' ), $post_id ) );
		}

		$existing = self::already_imported( $url );

		if ( $existing > 0 ) {
			return self::plan_existing( $existing, $url, $input, $post_id );
		}

		$head     = wp_safe_remote_head(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 3,
			)
		);
		$warnings = array();
		$type     = '';
		$size     = 0;

		if ( is_wp_error( $head ) ) {
			return self::refuse( sprintf( /* translators: %s: error */ __( 'The address could not be reached safely: %s', 'rox-dynamic-cpt-fields-engine' ), $head->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $head );

		if ( $code >= 200 && $code < 300 ) {
			$type = strtolower( trim( explode( ';', (string) wp_remote_retrieve_header( $head, 'content-type' ) )[0] ) );
			$size = (int) wp_remote_retrieve_header( $head, 'content-length' );

			if ( '' !== $type && ! in_array( $type, self::TYPES, true ) ) {
				/* translators: %s: content type */
				return self::refuse( sprintf( __( 'The server says this is "%s", not a JPEG, PNG, GIF or WebP image.', 'rox-dynamic-cpt-fields-engine' ), $type ) );
			}

			if ( $size > self::max_bytes() ) {
				/* translators: 1: size, 2: limit */
				return self::refuse( sprintf( __( 'The file is %1$s, larger than the %2$s limit.', 'rox-dynamic-cpt-fields-engine' ), size_format( $size ), size_format( self::max_bytes() ) ) );
			}
		} elseif ( 404 === $code || 410 === $code ) {
			/* translators: %d: status code */
			return self::refuse( sprintf( __( 'The server answered %d: there is no file at this address.', 'rox-dynamic-cpt-fields-engine' ), $code ) );
		} else {
			$warnings[] = __( 'The server did not answer the header check, so the type and size are checked during the import.', 'rox-dynamic-cpt-fields-engine' );
		}

		return array(
			/* translators: %s: host */
			'summary'     => sprintf( 'Import an image from %s into the Media Library.', (string) wp_parse_url( $url, PHP_URL_HOST ) ),
			'preview'     => array_filter(
				array(
					'url'         => $url,
					'type'        => '' !== $type ? $type : null,
					'size'        => $size > 0 ? size_format( $size ) : null,
					'alt'         => $input['alt'] ?? null,
					'title'       => $input['title'] ?? null,
					'attached_to' => $post_id ?: null,
				),
				static fn( $value ) => null !== $value
			),
			'impact'      => array( __( 'The image is downloaded once and stored in the Media Library; its type and size are checked again from the file itself.', 'rox-dynamic-cpt-fields-engine' ) ),
			'warnings'    => $warnings,
			'fingerprint' => 'new|' . $url,
			'url'         => $url,
			'existing'    => 0,
		);
	}

	/**
	 * Download, check and store the image.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @param array<string, mixed> $plan  The plan.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( array $input, array $plan ): array|WP_Error {
		if ( (int) $plan['existing'] > 0 ) {
			$existing = (int) $plan['existing'];
			$columns  = (array) ( $plan['columns'] ?? array() );

			if ( array() !== $columns ) {
				// wp_update_post() expects slashed data.
				$done = wp_update_post( wp_slash( array( 'ID' => $existing ) + $columns ), true );

				if ( is_wp_error( $done ) ) {
					return $done;
				}
			}

			if ( null !== ( $plan['alt'] ?? null ) ) {
				update_post_meta( $existing, '_wp_attachment_image_alt', (string) $plan['alt'] );
			}

			return self::describe_attachment( $existing, true );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$url  = (string) $plan['url'];
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$base = sanitize_file_name( pathinfo( $path, PATHINFO_FILENAME ) );
		$base = '' !== $base ? $base : 'image';
		$tmp  = wp_tempnam( $base );

		$only_images = null;

		try {
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 15,
					'redirection'         => 3,
					'stream'              => true,
					'filename'            => $tmp,
					'limit_response_size' => self::max_bytes() + 1,
				)
			);

			if ( is_wp_error( $response ) ) {
				return self::refuse( sprintf( /* translators: %s: error */ __( 'The download failed: %s', 'rox-dynamic-cpt-fields-engine' ), $response->get_error_message() ) );
			}

			$code = (int) wp_remote_retrieve_response_code( $response );

			if ( 200 !== $code ) {
				/* translators: %d: status code */
				return self::refuse( sprintf( __( 'The server answered %d instead of sending the image.', 'rox-dynamic-cpt-fields-engine' ), $code ) );
			}

			clearstatcache( true, $tmp );
			$size = (int) @filesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			if ( $size <= 0 ) {
				return self::refuse( __( 'The server sent an empty file.', 'rox-dynamic-cpt-fields-engine' ) );
			}

			if ( $size > self::max_bytes() ) {
				/* translators: %s: limit */
				return self::refuse( sprintf( __( 'The file is larger than the %s limit.', 'rox-dynamic-cpt-fields-engine' ), size_format( self::max_bytes() ) ) );
			}

			// The type comes from the file's content, never from the URL or a header.
			$mime = (string) wp_get_image_mime( $tmp );
			$ext  = array_search( $mime, self::TYPES, true );

			if ( false === $ext ) {
				return self::refuse( __( 'The file is not a JPEG, PNG, GIF or WebP image.', 'rox-dynamic-cpt-fields-engine' ) );
			}

			$dimensions = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $tmp ) : @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			if ( ! is_array( $dimensions ) || (int) $dimensions[0] < 1 || (int) $dimensions[1] < 1 ) {
				return self::refuse( __( 'The image could not be read.', 'rox-dynamic-cpt-fields-engine' ) );
			}

			if ( (int) $dimensions[0] * (int) $dimensions[1] > self::MAX_PIXELS ) {
				return self::refuse( __( 'The image has too many pixels to be processed safely.', 'rox-dynamic-cpt-fields-engine' ) );
			}

			$name    = $base . '.' . $ext;
			$allowed = array(
				'jpg|jpeg|jpe' => 'image/jpeg',
				'png'          => 'image/png',
				'gif'          => 'image/gif',
				'webp'         => 'image/webp',
			);
			$check   = wp_check_filetype_and_ext( $tmp, $name, $allowed );

			if ( empty( $check['type'] ) || $check['type'] !== $mime ) {
				return self::refuse( __( 'The file did not pass WordPress\'s file type check.', 'rox-dynamic-cpt-fields-engine' ) );
			}

			// While storing, WordPress may accept only these types, whatever the site allows otherwise.
			$only_images = static fn() => $allowed;
			add_filter( 'upload_mimes', $only_images, PHP_INT_MAX );

			$file = array(
				'name'     => $name,
				'tmp_name' => $tmp,
			);
			$data = array();

			if ( isset( $input['title'] ) && '' !== trim( (string) $input['title'] ) ) {
				$data['post_title'] = sanitize_text_field( (string) $input['title'] );
			}

			$id = media_handle_sideload( $file, (int) ( $input['post_id'] ?? 0 ), null, $data );

			if ( is_wp_error( $id ) ) {
				return $id;
			}

			$id = (int) $id;

			if ( isset( $input['alt'] ) ) {
				update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $input['alt'] ) );
			}

			update_post_meta( $id, self::SOURCE_META, esc_url_raw( $url ) );

			return self::describe_attachment( $id, false );
		} finally {
			// Removed here so a throw inside media_handle_sideload() cannot leave it on.
			if ( null !== $only_images ) {
				remove_filter( 'upload_mimes', $only_images, PHP_INT_MAX );
			}

			if ( is_string( $tmp ) && '' !== $tmp && file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
		}
	}

	/**
	 * Plan for a URL imported before: nothing is downloaded, but the alt, title and
	 * post_id sent are applied to the existing image and shown in the preview.
	 *
	 * @param int                  $existing Attachment id.
	 * @param string               $url      URL.
	 * @param array<string, mixed> $input    Validated input.
	 * @param int                  $post_id  Post to attach to, 0 for none.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function plan_existing( int $existing, string $url, array $input, int $post_id ): array|WP_Error {
		$attachment = get_post( $existing );
		$columns    = array();
		$changes    = array();
		$warnings   = array();
		$alt        = null;

		if ( isset( $input['title'] ) && '' !== trim( (string) $input['title'] ) ) {
			$title = sanitize_text_field( (string) $input['title'] );

			if ( $title !== $attachment->post_title ) {
				$columns['post_title'] = $title;
				$changes['title']      = array(
					'before' => $attachment->post_title,
					'after'  => $title,
				);
			}
		}

		if ( isset( $input['alt'] ) ) {
			$alt_before = (string) get_post_meta( $existing, '_wp_attachment_image_alt', true );
			$alt_after  = sanitize_text_field( (string) $input['alt'] );

			if ( $alt_after !== $alt_before ) {
				$alt            = $alt_after;
				$changes['alt'] = array(
					'before' => $alt_before,
					'after'  => $alt_after,
				);
			}
		}

		if ( $post_id > 0 && $post_id !== (int) $attachment->post_parent ) {
			if ( (int) $attachment->post_parent > 0 ) {
				/* translators: 1: attachment id, 2: post id */
				$warnings[] = sprintf( __( 'The image (id %1$d) stays attached to post %2$d: an image belongs to one post only. It can still be used on any post, for example as its featured image.', 'rox-dynamic-cpt-fields-engine' ), $existing, (int) $attachment->post_parent );
			} else {
				$columns['post_parent']  = $post_id;
				$changes['attached_to'] = array(
					'before' => null,
					'after'  => $post_id,
				);
			}
		}

		if ( array() !== $changes && ! current_user_can( 'edit_post', $existing ) ) {
			/* translators: %d: attachment id */
			return new WP_Error( 'rdcfe_mcp_forbidden', sprintf( __( 'This image was already imported (id %d), and you may not edit it.', 'rox-dynamic-cpt-fields-engine' ), $existing ) );
		}

		return array(
			'summary'     => array() === $changes
				? sprintf( 'This image was already imported (id %d); nothing is downloaded again.', $existing )
				: sprintf( 'This image was already imported (id %d); nothing is downloaded again, and the changes below are made to it.', $existing ),
			'preview'     => array_filter(
				array(
					'url'      => $url,
					'existing' => $existing,
					'changes'  => $changes ?: null,
				),
				static fn( $value ) => null !== $value
			),
			'impact'      => array(),
			'warnings'    => $warnings,
			'fingerprint' => 'existing|' . $existing . '|' . md5( (string) wp_json_encode( array( $attachment->post_title, $attachment->post_parent, get_post_meta( $existing, '_wp_attachment_image_alt', true ) ) ) ),
			'url'         => $url,
			'existing'    => $existing,
			'columns'     => $columns,
			'alt'         => $alt,
		);
	}

	/**
	 * A URL that may be fetched, or why not.
	 *
	 * @param string $url URL.
	 * @return string|WP_Error
	 */
	private static function check_url( string $url ): string|WP_Error {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return self::refuse( __( 'Only a full http:// or https:// address can be imported.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return self::refuse( __( 'Addresses with a user name or password are not imported.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		// Refuses private, loopback and reserved addresses (after resolving the host) and odd ports.
		if ( ! wp_http_validate_url( $url ) ) {
			return self::refuse( __( 'This address is not allowed: it points to a private or local network, or uses a port WordPress does not fetch from.', 'rox-dynamic-cpt-fields-engine' ) );
		}

		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Id of an attachment already imported from this URL, or 0.
	 *
	 * @param string $url URL.
	 * @return int
	 */
	private static function already_imported( string $url ): int {
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		return (int) ( $found[0] ?? 0 );
	}

	/**
	 * What the AI needs about an attachment.
	 *
	 * @param int  $id       Attachment id.
	 * @param bool $existing Whether it was already there.
	 * @return array<string, mixed>
	 */
	private static function describe_attachment( int $id, bool $existing ): array {
		$meta = wp_get_attachment_metadata( $id );

		return array(
			'id'       => $id,
			'url'      => (string) wp_get_attachment_url( $id ),
			'type'     => (string) get_post_mime_type( $id ),
			'width'    => (int) ( $meta['width'] ?? 0 ),
			'height'   => (int) ( $meta['height'] ?? 0 ),
			'alt'      => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'existing' => $existing,
			'next'     => 'Use this id as featured_image in create-post / update-post, as the value of an image field, or in core/image of a template.',
		);
	}

	/**
	 * Largest file, in bytes.
	 *
	 * @return int
	 */
	private static function max_bytes(): int {
		/**
		 * Filters the largest file import-media downloads, in bytes (10 MB by default).
		 *
		 * @since 1.3.0
		 *
		 * @param int $bytes Limit.
		 */
		return max( 1024, (int) apply_filters( 'rdcfe_mcp_media_max_bytes', self::MAX_BYTES ) );
	}

	/**
	 * Refusal.
	 *
	 * @param string $message Why.
	 * @return WP_Error
	 */
	private static function refuse( string $message ): WP_Error {
		return new WP_Error( 'rdcfe_mcp_media_refused', __( 'Nothing was imported.', 'rox-dynamic-cpt-fields-engine' ) . ' ' . $message );
	}
}
