<?php
/**
 * Action and filter ordering used by WordPress 6.7.1.
 *
 * Priority order follows WP_Hook::add_filter(), which sorts priorities with
 * ksort( ..., SORT_NUMERIC ), and WP_Hook::apply_filters(), which runs each
 * priority in that order and keeps registration order inside one priority.
 * See wp-includes/class-wp-hook.php (add_filter, apply_filters, do_action)
 * and wp-includes/plugin.php (add_filter, apply_filters, do_action).
 */

class Gfedf_WP_Hook {

	/** @var array<int, array<string, array{function: callable, accepted_args: int}>> */
	public $callbacks = array();

	/**
	 * @param callable $callback Callback to register.
	 */
	public function add_filter( string $hook_name, $callback, int $priority, int $accepted_args ): void {
		$unique_id = gfedf_wp_filter_unique_id( $callback );
		$priority_existed = isset( $this->callbacks[ $priority ] );

		$this->callbacks[ $priority ][ $unique_id ] = array(
			'function'      => $callback,
			'accepted_args' => $accepted_args,
		);

		if ( ! $priority_existed && count( $this->callbacks ) > 1 ) {
			ksort( $this->callbacks, SORT_NUMERIC );
		}
	}

	/**
	 * @param mixed $value Value being filtered. Included again as $args[0].
	 * @param array $args  Arguments passed to each callback.
	 * @return mixed
	 */
	public function apply_filters( $value, array $args ) {
		if ( ! $this->callbacks ) {
			return $value;
		}

		$num_args = count( $args );

		foreach ( $this->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$args[0] = $value;
				$accepted_args = $callback['accepted_args'];

				if ( 0 === $accepted_args ) {
					$value = call_user_func( $callback['function'] );
				} elseif ( $accepted_args >= $num_args ) {
					$value = call_user_func_array( $callback['function'], $args );
				} else {
					$value = call_user_func_array(
						$callback['function'],
						array_slice( $args, 0, $accepted_args )
					);
				}
			}
		}

		return $value;
	}

	/**
	 * @param array $args Arguments passed to the action callbacks.
	 */
	public function do_action( array $args ): void {
		$this->apply_filters( '', $args );
	}

	/**
	 * @param callable|false $callback Callback to look up, or false for any.
	 * @return bool|int
	 */
	public function has_filter( $callback = false ) {
		if ( false === $callback ) {
			return $this->callbacks !== array();
		}

		$unique_id = gfedf_wp_filter_unique_id( $callback );

		foreach ( $this->callbacks as $priority => $callbacks ) {
			if ( isset( $callbacks[ $unique_id ] ) ) {
				return $priority;
			}
		}

		return false;
	}

	public function remove_filter( $callback, int $priority ): bool {
		$unique_id = gfedf_wp_filter_unique_id( $callback );

		if ( ! isset( $this->callbacks[ $priority ][ $unique_id ] ) ) {
			return false;
		}

		unset( $this->callbacks[ $priority ][ $unique_id ] );

		if ( $this->callbacks[ $priority ] === array() ) {
			unset( $this->callbacks[ $priority ] );
		}

		return true;
	}
}

/**
 * Build the same callback key shape WordPress uses for object and string callbacks.
 *
 * @param callable $callback Callback being registered.
 */
function gfedf_wp_filter_unique_id( $callback ): string {
	if ( is_string( $callback ) ) {
		return $callback;
	}

	if ( is_object( $callback ) ) {
		return spl_object_hash( $callback );
	}

	$callback = (array) $callback;

	if ( is_object( $callback[0] ) ) {
		return spl_object_hash( $callback[0] ) . $callback[1];
	}

	return $callback[0] . '::' . $callback[1];
}

/**
 * @param callable $callback Callback to register.
 */
function add_filter( string $hook_name, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	global $wp_filter;

	if ( ! isset( $wp_filter[ $hook_name ] ) ) {
		$wp_filter[ $hook_name ] = new Gfedf_WP_Hook();
	}

	$wp_filter[ $hook_name ]->add_filter( $hook_name, $callback, $priority, $accepted_args );

	return true;
}

/**
 * @param mixed $value Value to pass through the filter.
 * @return mixed
 */
function apply_filters( string $hook_name, $value, ...$args ) {
	global $wp_filter;

	if ( ! isset( $wp_filter[ $hook_name ] ) ) {
		return $value;
	}

	array_unshift( $args, $value );

	return $wp_filter[ $hook_name ]->apply_filters( $value, $args );
}

/**
 * @param callable|false $callback Callback to look up, or false for any.
 * @return bool|int
 */
function has_filter( string $hook_name, $callback = false ) {
	global $wp_filter;

	if ( ! isset( $wp_filter[ $hook_name ] ) ) {
		return false;
	}

	return $wp_filter[ $hook_name ]->has_filter( $callback );
}

/**
 * @param callable $callback Callback to remove.
 */
function remove_filter( string $hook_name, $callback, int $priority = 10 ): bool {
	global $wp_filter;

	if ( ! isset( $wp_filter[ $hook_name ] ) ) {
		return false;
	}

	return $wp_filter[ $hook_name ]->remove_filter( $callback, $priority );
}

/**
 * @param callable $callback Callback to register.
 */
function add_action( string $hook_name, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	return add_filter( $hook_name, $callback, $priority, $accepted_args );
}

function do_action( string $hook_name, ...$args ): void {
	global $wp_filter;

	if ( ! isset( $wp_filter[ $hook_name ] ) ) {
		return;
	}

	if ( $args === array() ) {
		$args[] = '';
	}

	$wp_filter[ $hook_name ]->do_action( $args );
}

/**
 * @param callable|false $callback Callback to look up, or false for any.
 * @return bool|int
 */
function has_action( string $hook_name, $callback = false ) {
	return has_filter( $hook_name, $callback );
}

function gfedf_reset_hooks(): void {
	$GLOBALS['wp_filter'] = array();
	$GLOBALS['shortcode_tags'] = array();
}
