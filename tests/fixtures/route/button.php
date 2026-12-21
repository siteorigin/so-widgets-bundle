<?php
/** A theme receives public template variables in the context of the selected widget. */
defined( 'WP_CLI' ) && WP_CLI || exit;

echo '<strong class="test-theme-button" data-widget="' . esc_attr( $this->id_base ) . '">' . esc_html( $text ) . '</strong>';
