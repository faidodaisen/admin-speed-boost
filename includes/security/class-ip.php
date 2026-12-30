<?php
/**
 * Client IP resolver for the security modules.
 *
 * REMOTE_ADDR is the only value the web server vouches for, so it is the
 * default. In Cloudflare mode the CF-Connecting-IP header is used, but only
 * when REMOTE_ADDR itself is a Cloudflare edge address. Anyone can send that
 * header; trusting it from any other peer would let an attacker pick the IP
 * the limiter counts against (and lock out someone else).
 *
 * Pure PHP apart from apply_filters(), so it is unit-testable without
 * WordPress.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPASB_Security_IP {

	const MODE_REMOTE     = 'remote';
	const MODE_CLOUDFLARE = 'cloudflare';

	/**
	 * Cloudflare edge ranges, from https://www.cloudflare.com/ips-v4 and
	 * /ips-v6. The plugin never downloads them. The wpasb_trusted_proxies
	 * filter can add ranges for other proxies that send CF-Connecting-IP.
	 *
	 * @return string[]
	 */
	public static function cloudflare_ranges() {
		return [
			// IPv4.
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			// IPv6.
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		];
	}

	/**
	 * Proxy addresses whose CF-Connecting-IP header is believed.
	 *
	 * @return string[] CIDR ranges or single IPs.
	 */
	public static function trusted_proxies( $mode ) {
		$ranges = self::MODE_CLOUDFLARE === $mode ? self::cloudflare_ranges() : [];

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Proxy ranges whose CF-Connecting-IP header is trusted. Only
			 * consulted in Cloudflare mode; in the default mode the header
			 * is never read.
			 *
			 * @param string[] $ranges CIDR ranges or single IPs.
			 * @param string   $mode   Proxy mode.
			 */
			$ranges = apply_filters( 'wpasb_trusted_proxies', $ranges, $mode );
		}

		return is_array( $ranges ) ? $ranges : [];
	}

	/**
	 * The visitor's IP, or '' when none can be determined.
	 *
	 * @param string     $mode   self::MODE_REMOTE or self::MODE_CLOUDFLARE.
	 * @param array|null $server Defaults to $_SERVER (injectable for tests).
	 */
	public static function resolve( $mode = self::MODE_REMOTE, $server = null ) {
		if ( null === $server ) {
			$server = $_SERVER;
		}

		$remote = isset( $server['REMOTE_ADDR'] ) && is_string( $server['REMOTE_ADDR'] ) ? self::normalize( $server['REMOTE_ADDR'] ) : '';

		if ( '' === $remote || self::MODE_CLOUDFLARE !== $mode ) {
			return $remote;
		}

		if ( empty( $server['HTTP_CF_CONNECTING_IP'] ) || ! is_string( $server['HTTP_CF_CONNECTING_IP'] ) ) {
			return $remote;
		}

		if ( ! self::in_list( $remote, self::trusted_proxies( $mode ) ) ) {
			return $remote;
		}

		$client = self::normalize( $server['HTTP_CF_CONNECTING_IP'] );

		return '' !== $client ? $client : $remote;
	}

	/**
	 * Canonical text form of an IP, or '' when it is not one.
	 */
	public static function normalize( $ip ) {
		$ip = trim( (string) $ip );

		if ( '' === $ip || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}

		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

		if ( false === $packed ) {
			return '';
		}

		$text = inet_ntop( $packed );

		return false === $text ? '' : $text;
	}

	/**
	 * The address attempts are counted under. An IPv6 visitor normally owns a
	 * whole /64 and can use a new address for every guess, so the last 64 bits
	 * are dropped. IPv4 addresses written as IPv6 count as the IPv4 address.
	 */
	public static function bucket( $ip ) {
		$packed = self::to_binary( $ip );

		if ( 16 !== strlen( $packed ) ) {
			return self::normalize( $ip );
		}

		if ( 0 === strncmp( $packed, str_repeat( "\0", 10 ) . "\xff\xff", 12 ) ) {
			return (string) inet_ntop( substr( $packed, 12 ) );
		}

		return (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) );
	}

	/**
	 * Whether the address is private, loopback or otherwise not public.
	 */
	public static function is_private( $ip ) {
		return '' !== self::normalize( $ip )
			&& false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Packed binary form for the VARBINARY(16) column.
	 *
	 * @return string 4 or 16 bytes, '' when invalid.
	 */
	public static function to_binary( $ip ) {
		$ip = self::normalize( $ip );

		return '' === $ip ? '' : (string) inet_pton( $ip );
	}

	/**
	 * Whether $ip matches any entry (single IP or CIDR) in $list.
	 *
	 * @param string   $ip
	 * @param string[] $list
	 */
	public static function in_list( $ip, $list ) {
		if ( ! is_array( $list ) || ! $list ) {
			return false;
		}

		$packed = self::to_binary( $ip );
		if ( '' === $packed ) {
			return false;
		}

		foreach ( $list as $entry ) {
			if ( is_string( $entry ) && self::packed_in_cidr( $packed, $entry ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether $ip is inside $cidr ("1.2.3.0/24", "2400:cb00::/32" or a bare IP).
	 */
	public static function in_cidr( $ip, $cidr ) {
		$packed = self::to_binary( $ip );

		return '' !== $packed && self::packed_in_cidr( $packed, $cidr );
	}

	private static function packed_in_cidr( $packed, $cidr ) {
		$cidr = trim( (string) $cidr );

		if ( false !== strpos( $cidr, '/' ) ) {
			list( $net, $bits ) = explode( '/', $cidr, 2 );
			if ( ! ctype_digit( $bits ) ) {
				return false;
			}
			$bits = (int) $bits;
		} else {
			$net  = $cidr;
			$bits = null;
		}

		$net = self::to_binary( $net );

		// Different families (IPv4 vs IPv6) never match.
		if ( '' === $net || strlen( $net ) !== strlen( $packed ) ) {
			return false;
		}

		$max = strlen( $net ) * 8;
		if ( null === $bits ) {
			$bits = $max;
		}
		if ( $bits < 0 || $bits > $max ) {
			return false;
		}

		$bytes = intdiv( $bits, 8 );
		if ( $bytes && 0 !== strncmp( $packed, $net, $bytes ) ) {
			return false;
		}

		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}

		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;

		return ( ord( $packed[ $bytes ] ) & $mask ) === ( ord( $net[ $bytes ] ) & $mask );
	}

	/**
	 * Cleans an allowlist from textarea input or an array: valid IPs and
	 * CIDR ranges only, de-duplicated, at most $max entries.
	 *
	 * @param string|array $input
	 * @return string[]
	 */
	public static function clean_list( $input, $max = 100 ) {
		if ( is_string( $input ) ) {
			$input = preg_split( '/[\s,]+/', $input );
		}
		if ( ! is_array( $input ) ) {
			return [];
		}

		$out = [];
		foreach ( $input as $entry ) {
			if ( ! is_string( $entry ) ) {
				continue;
			}
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue;
			}

			if ( false !== strpos( $entry, '/' ) ) {
				list( $net, $bits ) = explode( '/', $entry, 2 );
				$net = self::normalize( $net );
				if ( '' === $net || ! ctype_digit( $bits ) ) {
					continue;
				}
				$max_bits = false !== strpos( $net, ':' ) ? 128 : 32;
				if ( (int) $bits > $max_bits ) {
					continue;
				}
				$entry = $net . '/' . (int) $bits;
			} else {
				$entry = self::normalize( $entry );
				if ( '' === $entry ) {
					continue;
				}
			}

			$out[ $entry ] = true;
			if ( count( $out ) >= $max ) {
				break;
			}
		}

		return array_keys( $out );
	}
}
