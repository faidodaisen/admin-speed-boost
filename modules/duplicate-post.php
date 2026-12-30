<?php
/**
 * Duplicate Page & Post module.
 *
 * The engine lives in includes/class-duplicate-post.php because a module file
 * can be included more than once (each Module_Loader instance re-includes it),
 * and redeclaring a class or function there would be fatal.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'duplicate-post',
	'name'        => 'Duplicate Page & Post',
	'description' => 'Add a Duplicate link to every post, page and custom post type list, plus a "Copy to a new draft" button in the classic editor. The copy keeps the content, taxonomies and custom fields, and is always a draft.',
	'default'     => true,
	'init'        => 'wpasb_duplicate_post_init',
];
