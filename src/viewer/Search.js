import { __, _n, sprintf } from '@wordpress/i18n';

// the first pages that contain the words, enough to read at a glance
const MAX_RESULTS = 50;

// search box over the book: the pages that contain the words, with a short excerpt; a click turns there, and the
// words stay marked on the pages until the search is cleared or closed
// pdf.js gives a page's text in pieces; pieces that touch on the same line are one word (ligatures
// like "fi"), a new line or a wider gap is a space. Each letter of the text remembers its piece and place, so a
// match can be marked where it is on the page
const readText = items => {
	let text = '';
	const map = [];
	let prev = null;
	const add = (char, at) => {
		if (/\s/.test(char)) {
			if (!text || ' ' === text[text.length - 1]) {
				return;
			}
			char = ' ';
		}
		text += char;
		map.push(at);
	};
	items.forEach((item, i) => {
		if ('string' !== typeof item.str) {
			return;
		}
		if (prev) {
			const size = Math.max(item.height, prev.height) || 1;
			const sameLine = Math.abs(item.transform[5] - prev.transform[5]) < size * 0.5;
			const gap = item.transform[4] - (prev.transform[4] + prev.width);
			if (prev.hasEOL || !sameLine || gap > size * 0.3 || gap < -size) {
				add(' ', null);
			}
		}
		// a letter-spaced heading comes as "L I G H T"; the spaces between its words are separate pieces
		const spaced = /^[\p{L}\p{N}]( [\p{L}\p{N}]){2,}$/u.test(item.str);
		[...item.str].forEach((char, c) => {
			if (!spaced || ' ' !== char) {
				add(char, [i, c]);
			}
		});
		prev = item;
	});
	if (' ' === text[text.length - 1]) {
		text = text.slice(0, -1);
		map.pop();
	}
	return { text, map };
};

// the same as pdf.js Util.transform
const multiply = (a, b) => [
	a[0] * b[0] + a[2] * b[1],
	a[1] * b[0] + a[3] * b[1],
	a[0] * b[2] + a[2] * b[3],
	a[1] * b[2] + a[3] * b[3],
	a[0] * b[4] + a[2] * b[5] + a[4],
	a[1] * b[4] + a[3] * b[5] + a[5]
];

let measure = null;
// how far into a piece some letters reach, as a share of the piece (a guess with a plain font, close enough to mark)
const share = (str, count) => {
	if (!count || count >= str.length) {
		return count ? 1 : 0;
	}
	measure = measure || document.createElement('canvas').getContext('2d');
	measure.font = '100px sans-serif';
	const all = measure.measureText(str).width;
	return all ? measure.measureText(str.slice(0, count)).width / all : count / str.length;
};

// a box around letters from..to of a piece, in percent of the page
const box = (item, from, to, viewport) => {
	const chars = [...item.str];
	const start = share(item.str, chars.slice(0, from).join('').length);
	const end = share(item.str, chars.slice(0, to).join('').length);
	const height = Math.hypot(item.transform[2], item.transform[3]) || item.height || 10;
	const length = item.width || 0;
	// the piece's own direction along the line, and up from it
	const dx = item.transform[0] / (Math.hypot(item.transform[0], item.transform[1]) || 1);
	const dy = item.transform[1] / (Math.hypot(item.transform[0], item.transform[1]) || 1);
	const [x, y] = [item.transform[4], item.transform[5]];
	const corners = [[start, -0.25], [end, -0.25], [start, 1], [end, 1]].map(([along, up]) => {
		const px = x + dx * length * along - dy * height * up;
		const py = y + dy * length * along + dx * height * up;
		const t = multiply(viewport.transform, [1, 0, 0, 1, px, py]);
		return [t[4], t[5]];
	});
	const xs = corners.map(c => c[0]);
	const ys = corners.map(c => c[1]);
	return {
		left: (Math.min(...xs) / viewport.width) * 100,
		top: (Math.min(...ys) / viewport.height) * 100,
		width: ((Math.max(...xs) - Math.min(...xs)) / viewport.width) * 100,
		height: ((Math.max(...ys) - Math.min(...ys)) / viewport.height) * 100
	};
};

export default class Search {
	constructor(book) {
		this.book = book;
		this.doc = book.doc;
		this.panel = null;
		this.texts = [];
		this.round = 0;
	}

	get open() {
		return !!this.panel;
	}

	toggle() {
		if (this.panel) {
			this.close(true);
		} else {
			this.show();
		}
	}

	// a page's text, read once from the PDF: { text, map, items, viewport }
	read(index) {
		if (!this.texts[index]) {
			this.texts[index] = this.book.pdf.getPage(index + 1)
				.then(async page => {
					const content = await page.getTextContent();
					return { ...readText(content.items), items: content.items, viewport: page.getViewport({ scale: 1 }) };
				})
				.catch(() => ({ text: '', map: [], items: [], viewport: null }));
		}
		return this.texts[index];
	}

	async text(index) {
		return (await this.read(index)).text;
	}

	// the words marked on a drawn page, over the picture and under its links
	async mark(index) {
		const page = this.book.pages[index];
		const query = this.marked;
		page?.querySelector(':scope > .alfb_marks')?.remove();
		if (!query || !page?.querySelector('canvas')) {
			return;
		}
		const { text, map, items, viewport } = await this.read(index);
		if (query !== this.marked || !viewport || page.querySelector(':scope > .alfb_marks') || !page.querySelector('canvas')) {
			return;
		}
		const lower = text.toLowerCase();
		const boxes = [];
		for (let at = lower.indexOf(query); at >= 0 && boxes.length < 200; at = lower.indexOf(query, at + query.length)) {
			// the letters of the match, piece by piece
			const parts = new Map();
			map.slice(at, at + query.length).forEach(place => {
				if (place) {
					const [i, c] = place;
					const part = parts.get(i) || [c, c];
					parts.set(i, [Math.min(part[0], c), Math.max(part[1], c)]);
				}
			});
			parts.forEach(([from, to], i) => boxes.push(box(items[i], from, to + 1, viewport)));
		}
		if (!boxes.length) {
			return;
		}
		const layer = this.doc.createElement('div');
		layer.className = 'alfb_marks';
		layer.setAttribute('aria-hidden', 'true');
		boxes.forEach(({ left, top, width, height }) => {
			const mark = this.doc.createElement('span');
			Object.assign(mark.style, { left: left + '%', top: top + '%', width: width + '%', height: height + '%' });
			layer.append(mark);
		});
		page.querySelector('canvas').after(layer);
	}

	// mark the words on every drawn page, or take the marks off (no words)
	markAll(query) {
		this.marked = query && query.length >= 2 ? query : '';
		this.book.pages.forEach((page, index) => this.mark(index));
	}

	show() {
		const { book, doc } = this;
		book.zoom?.close();
		book.thumbs?.close(false);
		book.contents?.close(false);

		this.panel = doc.createElement('div');
		this.panel.className = 'alfb_search';
		this.panel.setAttribute('role', 'search');

		this.input = doc.createElement('input');
		this.input.type = 'search';
		this.input.className = 'alfb_search_input';
		this.input.placeholder = __('Search in this book', 'softicon-flipbook');
		this.input.setAttribute('aria-label', this.input.placeholder);
		this.input.value = this.query || '';

		this.status = doc.createElement('p');
		this.status.className = 'alfb_search_status';
		this.status.setAttribute('aria-live', 'polite');

		this.list = doc.createElement('ul');

		// typing stays in the box: no page turns or zoom; Escape closes
		this.input.addEventListener('keydown', event => {
			event.stopPropagation();
			if ('Escape' === event.key) {
				event.preventDefault();
				this.close(true);
			}
		});
		let timer;
		this.input.addEventListener('input', () => {
			clearTimeout(timer);
			timer = setTimeout(() => this.run(), 250);
		});

		this.panel.append(this.input, this.status, this.list);
		book.stage.append(this.panel);
		this.input.focus({ preventScroll: true });
		book.onSearch();
		if (this.input.value) {
			this.run();
		}
	}

	async run() {
		const words = this.input.value.trim();
		const query = words.toLowerCase();
		const round = ++this.round;
		this.query = words;
		this.list.replaceChildren();
		this.markAll(query);
		if (query.length < 2) {
			this.status.textContent = '';
			return;
		}
		this.status.textContent = __('Searching…', 'softicon-flipbook');
		let found = 0;
		for (let index = 0; index < this.book.count && found < MAX_RESULTS; index++) {
			const text = await this.text(index);
			// a newer search started, or the box was closed
			if (round !== this.round || !this.panel) {
				return;
			}
			const at = text.toLowerCase().indexOf(query);
			if (at >= 0) {
				found++;
				this.list.append(this.entry(index, text, at, query.length));
			}
		}
		this.status.textContent = found
			/* translators: %s: number of pages */
			? sprintf(_n('Found on %s page', 'Found on %s pages', found, 'softicon-flipbook'), found)
			: __('No pages found.', 'softicon-flipbook');
	}

	// the words in their sentence, with the match marked; all text, no HTML from the PDF
	entry(index, text, at, length) {
		const { book, doc } = this;
		const li = doc.createElement('li');
		const button = doc.createElement('button');
		button.type = 'button';
		button.className = 'alfb_entry';

		const excerpt = doc.createElement('span');
		excerpt.className = 'alfb_entry_title';
		const start = Math.max(0, at - 40);
		const end = Math.min(text.length, at + length + 60);
		const mark = doc.createElement('mark');
		mark.textContent = text.slice(at, at + length);
		excerpt.append((start > 0 ? '…' : '') + text.slice(start, at), mark, text.slice(at + length, end) + (end < text.length ? '…' : ''));

		const number = doc.createElement('span');
		number.className = 'alfb_entry_num';
		number.textContent = this.book.label(index);

		button.append(excerpt, number);
		button.addEventListener('click', () => {
			this.close(false);
			book.go(index);
			book.searchBtn.focus();
		});
		li.append(button);
		return li;
	}

	close(refocus) {
		if (!this.panel) {
			return;
		}
		this.round++;
		this.panel.remove();
		this.panel = null;
		this.book.onSearch();
		// closed by the reader: the marks go too; a result clicked keeps them on its page
		if (refocus) {
			this.markAll('');
			this.book.searchBtn.focus();
		}
	}

	destroy() {
		this.close(false);
	}
}
