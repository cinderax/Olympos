<?php
namespace SchoolSportsMeet\Support;

defined( 'ABSPATH' ) || exit;

/** Small, forgiving CSV reader for files exported from Excel or Google Sheets. */
final class Csv {

	/**
	 * @return array{headers: string[], rows: array<int, array{line: int, values: array<string, string>}>, errors: string[]}
	 */
	public static function parse( string $content, int $max_rows = 1000 ): array {
		$result = array( 'headers' => array(), 'rows' => array(), 'errors' => array() );

		if ( 0 === strncmp( $content, "\xEF\xBB\xBF", 3 ) ) {
			$content = substr( $content, 3 ); // Excel's UTF-8 marker.
		}
		if ( '' === trim( $content ) ) {
			$result['errors'][] = 'The file is empty.';
			return $result;
		}
		if ( ! mb_check_encoding( $content, 'UTF-8' ) ) {
			$result['errors'][] = 'The file is not UTF-8. In Excel choose "CSV UTF-8" when saving.';
			return $result;
		}

		$first     = strtok( $content, "\r\n" );
		$first     = false === $first ? '' : $first;
		$delimiter = ',';
		$best      = substr_count( $first, ',' );
		foreach ( array( ';', "\t" ) as $candidate ) {
			if ( substr_count( $first, $candidate ) > $best ) {
				$best      = substr_count( $first, $candidate );
				$delimiter = $candidate;
			}
		}

		$stream = fopen( 'php://temp', 'r+' );
		fwrite( $stream, $content );
		rewind( $stream );

		$headers = null;
		$record  = 0;
		while ( false !== ( $cells = fgetcsv( $stream, 0, $delimiter, '"', '' ) ) ) {
			++$record;
			if ( array( null ) === $cells ) {
				continue; // Blank line.
			}
			$cells = array_map( fn( $c ) => trim( (string) $c ), $cells );

			if ( null === $headers ) {
				$headers = array_map( array( self::class, 'normalise_header' ), $cells );
				if ( count( array_filter( $headers ) ) !== count( array_unique( array_filter( $headers ) ) ) ) {
					$result['errors'][] = 'Two columns have the same heading.';
					break;
				}
				$result['headers'] = $headers;
				continue;
			}
			if ( '' === implode( '', $cells ) ) {
				continue; // A row of only empty cells.
			}
			if ( count( $result['rows'] ) >= $max_rows ) {
				$result['errors'][] = sprintf( 'The file has more than %d rows. Split it into smaller files.', $max_rows );
				break;
			}
			if ( count( $cells ) > count( $headers ) && '' !== implode( '', array_slice( $cells, count( $headers ) ) ) ) {
				$result['errors'][] = sprintf( 'Row %d has more columns than the heading row.', $record );
				continue;
			}

			$values = array();
			foreach ( $headers as $i => $name ) {
				if ( '' !== $name ) {
					$values[ $name ] = $cells[ $i ] ?? '';
				}
			}
			$result['rows'][] = array( 'line' => $record, 'values' => $values );
		}
		fclose( $stream );

		return $result;
	}

	public static function normalise_header( string $header ): string {
		$header = mb_strtolower( trim( $header ) );
		return (string) preg_replace( '/[^a-z0-9]+/', '_', trim( $header, " \t_-" ) );
	}

	/** A downloadable example file: heading row plus sample rows, with Excel's UTF-8 marker. */
	public static function build( array $rows ): string {
		$stream = fopen( 'php://temp', 'r+' );
		foreach ( $rows as $row ) {
			fputcsv( $stream, $row, ',', '"', '' );
		}
		rewind( $stream );
		$content = (string) stream_get_contents( $stream );
		fclose( $stream );
		return "\xEF\xBB\xBF" . $content;
	}

	/** Neutralise leading spreadsheet formula triggers (=, +, -, @, tab, CR) on text cells. */
	public static function safe_cell( string $value ): string {
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
