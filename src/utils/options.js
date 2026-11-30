import { __ } from '@wordpress/i18n';
import { icons } from './icons';
import { icons as shared } from '../vendor/softicon-tools/components/icons';

export const tabs = [
	{ name: 'general', title: __('General', 'softicon-flipbook'), className: 'general' },
	{ name: 'style', title: __('Style', 'softicon-flipbook'), className: 'style' }
];

export const pageModes = [
	{ label: __('Auto', 'softicon-flipbook'), value: 'auto', icon: icons.auto },
	{ label: __('Two pages', 'softicon-flipbook'), value: 'double', icon: icons.twoPages },
	{ label: __('One page', 'softicon-flipbook'), value: 'single', icon: icons.onePage }
];

export const sources = [
	{ label: __('PDF file', 'softicon-flipbook'), value: 'pdf', icon: icons.pdf },
	{ label: __('Images', 'softicon-flipbook'), value: 'images', icon: icons.images }
];

// tutorial videos on the SoftIcon YouTube channel (the Plugins screen links the playlist from includes/videos.php)
const LIST = '&list=PLJEAefIarF4g';
export const videos = {
	overview: 'https://www.youtube.com/watch?v=5geq69DXoN8' + LIST,
	add: 'https://www.youtube.com/watch?v=KGP_xpi8NGo' + LIST,
	design: 'https://www.youtube.com/watch?v=qqQeZQkX5ms' + LIST,
	reading: 'https://www.youtube.com/watch?v=1J7wCaUvugc' + LIST,
	lightbox: 'https://www.youtube.com/watch?v=XBJuUV9HpkA' + LIST,
	settings: 'https://www.youtube.com/watch?v=H9IxgIocY68' + LIST,
	promo: 'https://www.youtube.com/watch?v=Oj9sHOZbb3A' + LIST,
	shortcode: 'https://www.youtube.com/watch?v=slQlR4GTghg' + LIST,
	autoplay: 'https://www.youtube.com/watch?v=bkuMUupI92Y' + LIST,
	rtl: 'https://www.youtube.com/watch?v=MzZs4jJInFA' + LIST,
	languages: 'https://www.youtube.com/watch?v=GFwM7UV59NA' + LIST,
	// Pro features
	shelf: 'https://www.youtube.com/watch?v=9UY2KNYzkGk' + LIST,
	room: 'https://www.youtube.com/watch?v=esGMJ8md4HA' + LIST,
	drive: 'https://www.youtube.com/watch?v=VgHloxZaF0w' + LIST,
	multilingual: 'https://www.youtube.com/watch?v=pznoAE3-JzQ' + LIST,
	buttons: 'https://www.youtube.com/watch?v=fS5RMGkPQXk' + LIST,
	leads: 'https://www.youtube.com/watch?v=GxbrW_pyAdA' + LIST,
	protect: 'https://www.youtube.com/watch?v=5UNgRO22s_Q' + LIST,
	hotspots: 'https://www.youtube.com/watch?v=D7WiNswbHi8' + LIST,
	branding: 'https://www.youtube.com/watch?v=iOr2NJ0yaAA' + LIST,
	analytics: 'https://www.youtube.com/watch?v=ET4JXhOO-2s' + LIST,
	field: 'https://www.youtube.com/watch?v=BGlS_IKKagM' + LIST,
	bookmarks: 'https://www.youtube.com/watch?v=4-D5HxqV1yg' + LIST,
	pro: 'https://www.youtube.com/watch?v=LtCj7-J2qXI' + LIST,
	// what's new (November 2026): every new option step by step, and the 30-second promo
	whatsnew: 'https://www.youtube.com/watch?v=A_lgGx9x3Ew' + LIST,
	whatsnewPromo: 'https://www.youtube.com/watch?v=9o7efHaG-YM' + LIST
};

// the what's new video from the part about a panel's options (seconds)
export const whatsNewAt = seconds => 'https://www.youtube.com/watch?v=A_lgGx9x3Ew&t=' + seconds + 's' + LIST;

export const designs = [
	{ label: __('Classic', 'softicon-flipbook'), value: 'flat', icon: icons.classic },
	{ label: __('Hardcover', 'softicon-flipbook'), value: 'hardcover', icon: icons.hardcover }
];

export const lightboxTriggers = [
	{ label: __('Cover', 'softicon-flipbook'), value: 'cover', icon: icons.cover },
	{ label: __('Button', 'softicon-flipbook'), value: 'button', icon: icons.button },
	{ label: __('Text link', 'softicon-flipbook'), value: 'text', icon: icons.text },
	{ label: __('Any link', 'softicon-flipbook'), value: 'anchor', icon: icons.link }
];

// how the pages move: turned like a book, or scrolled in a column (always, or on phones only)
export const viewModes = [
	{ label: __('Turn', 'softicon-flipbook'), value: 'flip' },
	{ label: __('Scroll', 'softicon-flipbook'), value: 'scroll' },
	{ label: __('Scroll on phones', 'softicon-flipbook'), value: 'phone' }
];

// the lightbox popup: how much of the window height the book takes, and what shows around it
export const lightboxSizes = [
	{ label: __('Full screen', 'softicon-flipbook'), value: 'full' },
	{ label: __('Large', 'softicon-flipbook'), value: 'large' },
	{ label: __('Medium', 'softicon-flipbook'), value: 'medium' }
];

export const lightboxBackdrops = [
	{ label: __('Dark', 'softicon-flipbook'), value: 'dark' },
	{ label: __('Light', 'softicon-flipbook'), value: 'light' },
	{ label: __('Blurred', 'softicon-flipbook'), value: 'blur' }
];

export const aligns = [
	{ label: __('Left', 'softicon-flipbook'), value: 'left', icon: icons.alignLeft },
	{ label: __('Center', 'softicon-flipbook'), value: 'center', icon: icons.alignCenter },
	{ label: __('Right', 'softicon-flipbook'), value: 'right', icon: icons.alignRight }
];

// the cards in the Help panel
export const helpCards = [
	{ href: 'https://www.youtube.com/playlist?list=PLJEAefIarF4g', label: __('Video tutorials', 'softicon-flipbook'), icon: shared.video },
	{ href: 'https://wordpress.org/support/plugin/softicon-flipbook/', label: __('Get support', 'softicon-flipbook'), icon: shared.support },
	{ href: 'https://wordpress.org/support/plugin/softicon-flipbook/reviews/#new-post', label: __('Rate Flipbook', 'softicon-flipbook'), icon: shared.star },
	{ href: 'https://wordpress.org/plugins/author/softiconai/', label: __('More plugins', 'softicon-flipbook'), icon: shared.plugins }
];
