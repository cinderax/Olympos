<?php
/**
 * The Ten Giant Warriors (Dasa Maha Yodhayo): data and artwork helpers.
 *
 * The stories follow Mahavamsa, chapter 23. The event pairings are the site's
 * own theme idea: edit them here to match the events on the meet programme.
 *
 * @package OlymposTheme
 */

defined( 'ABSPATH' ) || exit;

const OLYMPOS_THEME_ARTIST = 'Ishan Vidyarathna';

/**
 * Warriors keyed by the artwork file name.
 *
 * "pos" and "zoom" frame the figure inside tight card and banner shapes.
 *
 * @return array<string, array<string, string|float>>
 */
function olympos_theme_warriors(): array {
	return array(
		'nandimitra'      => array(
			'name'  => 'Nandimitra',
			'si'    => 'නන්දිමිත්‍ර',
			'short' => 'Had the strength of ten elephants.',
			'known' => 'Enormous strength',
			'event' => 'Shot Put',
			'story' => 'A nephew of General Mitta, Nandimitra had the strength of ten elephants. He fought the invaders at Anuradhapura before he joined Prince Gamani.',
			'pos'   => '66% 12%',
			'zoom'  => 1.5,
		),
		'suranimala'      => array(
			'name'  => 'Suranimala',
			'si'    => 'සුරනිමල',
			'short' => 'Covered great distances on a single errand to Anuradhapura.',
			'known' => 'Long journeys in a single day',
			'event' => 'Distance Running',
			'story' => 'Suranimala was the youngest of seven sons. He made remarkably long journeys in a single day on an errand for Prince Dighabhaya, who then sent him to serve Gamani.',
			'pos'   => '46% 10%',
			'zoom'  => 1.44,
		),
		'mahasona'        => array(
			'name'  => 'Mahasona',
			'si'    => 'මහාසෝණ',
			'short' => 'Tore up great palm trees at ten years old.',
			'known' => 'Tearing up palm trees',
			'event' => 'High Jump & Power',
			'story' => 'Mahasona tore up young palms at seven and great palm trees at ten. He grew to have the strength of ten elephants.',
			'pos'   => '46% 10%',
			'zoom'  => 1.46,
		),
		'gotaimbara'      => array(
			'name'  => 'Gotaimbara',
			'si'    => 'ගෝඨයිම්බර',
			'short' => 'Short in build, he uprooted imbara trees to clear a field.',
			'known' => 'Uprooting imbara trees',
			'event' => 'Field Events & Tug of War',
			'story' => 'Gotaimbara was small in build but as strong as ten elephants. When his brothers cleared forest they left the imbara trees for him, and he pulled them up by the roots.',
			'pos'   => '50% 42%',
			'zoom'  => 1.66,
		),
		'theraputtabhaya' => array(
			'name'  => 'Theraputtabhaya',
			'si'    => 'ථේරපුත්තාභය',
			'short' => 'Threw stones that several men could not lift.',
			'known' => 'Hurling heavy stones',
			'event' => 'Heavy Throws',
			'story' => 'As a boy Theraputtabhaya threw stones that four or five men could not lift. At sixteen his father gave him a huge club, and with it he felled palm trees. His name means the son of the monk.',
			'pos'   => '68% 12%',
			'zoom'  => 1.5,
		),
		'bharana'         => array(
			'name'  => 'Bharana',
			'si'    => 'මහාභරණ',
			'short' => 'Ran down hares as a boy, and deer and boar at sixteen.',
			'known' => 'Speed on foot',
			'event' => 'Sprints',
			'story' => 'Before he was twelve Bharana ran down hares. By sixteen he was hunting antelope, elk and wild boar.',
			'pos'   => '64% 10%',
			'zoom'  => 1.44,
		),
		'velusumana'      => array(
			'name'  => 'Velusumana',
			'si'    => 'වේළුසුමන',
			'short' => 'Rode a Sindhu horse that no one else could mount.',
			'known' => 'Horsemanship',
			'event' => 'Relays',
			'story' => 'Velusumana mounted a Sindhu horse that no one else could ride, and galloped it in a circle so smoothly that it looked like an unbroken chain of riders. The king then took him into service.',
			'pos'   => '46% 10%',
			'zoom'  => 1.46,
		),
		'khanjadeva'      => array(
			'name'  => 'Khanjadeva',
			'si'    => 'ඛංචදේව',
			'short' => 'Walked with a limp, yet could swing a buffalo by its leg.',
			'known' => 'Strength despite a limp',
			'event' => 'Hurdles & Agility',
			'story' => 'Khanjadeva walked with a slight limp. Hunting buffaloes, he would seize one by the leg, whirl it over his head and throw it to the ground.',
			'pos'   => '70% 10%',
			'zoom'  => 1.54,
		),
		'phussadeva'      => array(
			'name'  => 'Phussadeva',
			'si'    => 'ඵුස්සදේව',
			'short' => 'A master archer whose conch blast stunned all who heard it.',
			'known' => 'Archery',
			'event' => 'Throws',
			'story' => 'Phussadeva could shoot an arrow through a wagon of sand, stacked hides, or thick slabs of wood and metal. The blast of his conch struck fear into those who heard it.',
			'pos'   => '42% 10%',
			'zoom'  => 1.48,
		),
		'labhiyavasabha'  => array(
			'name'  => 'Labhiyavasabha',
			'si'    => 'ලභියවසභ',
			'short' => 'Built a reservoir, moving the earth of a dozen men.',
			'known' => 'Building a reservoir single-handed',
			'event' => 'Long Jump & Triple Jump',
			'story' => 'At twenty Labhiyavasabha dug a reservoir by himself, moving as much earth as ten or twelve men. The field beside it was named after him.',
			'pos'   => '30% 10%',
			'zoom'  => 1.48,
		),
	);
}

/**
 * URL of a bundled artwork file, or an empty string when it is missing.
 *
 * @param string $id    Warrior key.
 * @param bool   $large Use the 1200 px file instead of the 640 px one.
 */
function olympos_theme_warrior_image_url( string $id, bool $large = true ): string {
	$file = 'assets/images/warriors/' . $id . ( $large ? '' : '-sm' ) . '.webp';
	return is_readable( get_theme_file_path( $file ) ) ? get_theme_file_uri( $file ) : '';
}

/**
 * Markup for a warrior used as artwork. Decorative: names are written beside it.
 *
 * @param string $id      Warrior key.
 * @param string $variant card, tile, banner, side-left, side-right or footer.
 * @param float  $zoom    Overrides the warrior's own zoom when above zero.
 */
function olympos_theme_warrior_art( string $id, string $variant, float $zoom = 0.0 ): string {
	$warriors = olympos_theme_warriors();
	$large    = ! in_array( $variant, array( 'card', 'tile' ), true );
	$url      = isset( $warriors[ $id ] ) ? olympos_theme_warrior_image_url( $id, $large ) : '';
	if ( '' === $url ) {
		return '';
	}
	$warrior = $warriors[ $id ];
	$zoom    = $zoom > 0 ? $zoom : (float) $warrior['zoom'];

	return sprintf(
		'<span class="ol-art ol-art--%1$s" aria-hidden="true"><img src="%2$s" alt="" width="640" height="640" loading="%3$s" decoding="async" style="object-position:%4$s;transform-origin:%4$s;transform:scale(%5$s)"></span>',
		esc_attr( $variant ),
		esc_url( $url ),
		'banner' === $variant ? 'eager' : 'lazy',
		esc_attr( (string) $warrior['pos'] ),
		esc_attr( (string) $zoom )
	);
}

/**
 * Link to a warrior's profile. JavaScript opens it in a dialog instead.
 */
function olympos_theme_warrior_url( string $id ): string {
	$base = olympos_theme_section_url( 'warriors', 'warriors' );
	return str_contains( $base, '#' ) ? $base : $base . '#warrior-' . $id;
}
