<?php
defined( 'WP_CLI' ) && WP_CLI || exit;

// A theme can use loop helpers and core filters without knowledge of renderer internals.
echo '<section class="theme-entry" data-entry="' . esc_attr( get_the_ID() ) . '" data-length="' . esc_attr( apply_filters( 'excerpt_length', 55 ) ) . '">';
SiteOrigin_Widget_Blog_Widget::post_featured_image( $settings, true, 'medium' );
SiteOrigin_Widget_Blog_Widget::content_wrapper( $settings, array( 'padding' => '13px' ) );
SiteOrigin_Widget_Blog_Widget::generate_post_title( $settings );
SiteOrigin_Widget_Blog_Widget::post_meta( $settings );
SiteOrigin_Widget_Blog_Widget::output_content( $settings, 9 );
echo '</div></section>';
