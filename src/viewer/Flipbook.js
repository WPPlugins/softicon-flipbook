/* global __webpack_public_path__ */
import { __, sprintf } from '@wordpress/i18n';
import { playFlip } from './sound';

const svg = path => `<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="${path}"/></svg>`;

const icons = {
	prev: svg('M15.4 7.4 14 6l-6 6 6 6 1.4-1.4L10.8 12z'),
	next: svg('M8.6 16.6 10 18l6-6-6-6-1.4 1.4 4.6 4.6z'),
	fullscreen: svg('M7 14H5v5h5v-2H7zm-2-4h2V7h3V5H5zm12 7h-3v2h5v-5h-2zM14 5v2h3v3h2V5z'),
	exitFullscreen: svg('M5 16h3v3h2v-5H5zm3-8H5v2h5V5H8zm6 11h2v-3h3v-2h-5zm2-11V5h-2v5h5V8z'),
	download: svg('M19 9h-4V3H9v6H5l7 7zM5 18v2h14v-2z'),
	soundOn: svg('M3 9v6h4l5 5V4L7 9zm13.5 3A4.5 4.5 0 0 0 14 8v8a4.5 4.5 0 0 0 2.5-4M14 3.2v2.1a7 7 0 0 1 0 13.4v2.1a9 9 0 0 0 0-17.6'),
	soundOff: svg('M16.5 12A4.5 4.5 0 0 0 14 8v2.2l2.5 2.5zm2.5 0a7 7 0 0 1-.6 2.8l1.5 1.5A9 9 0 0 0 14 3.2v2.1a7 7 0 0 1 5 6.7M4.3 3 3 4.3 7.7 9H3v6h4l5 5v-6.7l4.3 4.3a7 7 0 0 1-2.3 1.2v2.1a9 9 0 0 0 3.7-1.8l2 2 1.3-1.3-9-9zM12 4 9.9 6.1 12 8.2z')
};

// pages kept rendered on each side of the open spread
const AHEAD = 4;
const KEEP = 10;

// pdf.js CMaps and standard fonts, stored as base64 JSON by webpack.config.js
class JsonDataFactory {
	constructor(urls) {
		this.urls = urls;
	}

	async fetch({ kind, filename }) {
		const url = this.urls[kind] + filename + '.json';
		const response = await fetch(url);
		if (!response.ok) {
			throw new Error('Unable to load ' + url);
		}
		const binary = atob(await response.json());
		const bytes = new Uint8Array(binary.length);
		for (let i = 0; i < binary.length; i++) {
			bytes[i] = binary.charCodeAt(i);
		}
		return bytes;
	}
}

export default class Flipbook {
	constructor(root, config, { editor = false } = {}) {
		this.root = root;
		this.doc = root.ownerDocument;
		this.win = this.doc.defaultView || window;
		this.config = config;
		this.editor = editor;
		this.sound = !!config.flipSound && !editor;
		this.pages = [];
		this.rendered = [];
		this.queue = Promise.resolve();
		this.destroyed = false;
		this.listeners = [];
	}

	async init() {
		this.stage = this.root.querySelector('.alfb_stage');
		this.root.classList.add('alfb_js');

		try {
			const { PageFlip } = await import(/* webpackChunkName: "page-flip" */ 'page-flip/dist/js/page-flip.module.js');
			const size = 'images' === this.config.source ? this.imageSize() : await this.openPdf();
			if (this.destroyed) {
				return;
			}
			this.build(PageFlip, size);
		} catch (error) {
			if (!this.destroyed) {
				this.fail(error);
			}
		}
	}

	async openPdf() {
		const base = __webpack_public_path__ + 'pdfjs/';
		const pdfjs = await import(/* webpackChunkName: "pdfjs" */ 'pdfjs-dist/legacy/build/pdf.mjs');
		pdfjs.GlobalWorkerOptions.workerSrc = base + 'pdf.worker.min.js';

		this.task = pdfjs.getDocument({
			url: this.config.pdf,
			cMapUrl: base + 'cmaps/',
			cMapPacked: true,
			standardFontDataUrl: base + 'standard_fonts/',
			BinaryDataFactory: JsonDataFactory,
			// JavaScript image decoders instead of WebAssembly
			useWasm: false,
			wasmUrl: base + 'decoders/',
			// load the PDF fonts into the document that holds the canvases (the editor canvas is an iframe)
			ownerDocument: this.doc,
			// big files stream in, only the pages being shown are fetched
			disableAutoFetch: true,
			// pdf.js warnings (missing system fonts, JS fallbacks) are not useful to site visitors
			verbosity: pdfjs.VerbosityLevel.ERRORS
		});
		this.pdf = await this.task.promise;
		this.count = this.pdf.numPages;

		const first = await this.pdf.getPage(1);
		const { width, height } = first.getViewport({ scale: 1 });
		return { width, height };
	}

	imageSize() {
		const images = this.config.images || [];
		this.count = images.length;
		const first = images.find(image => image.width && image.height);
		return first ? { width: first.width, height: first.height } : { width: 3, height: 4 };
	}

	build(PageFlip, size) {
		const { pageMode, showCover, maxHeight, startPage } = this.config;
		const ratio = size.width / size.height;
		const maxWidth = Math.max(100, Math.floor(maxHeight * ratio));
		this.ratio = ratio;
		this.maxWidth = maxWidth;

		for (let i = 0; i < this.count; i++) {
			const page = this.doc.createElement('div');
			page.className = 'alfb_page';
			page.setAttribute('role', 'img');
			/* translators: %d: page number */
			page.setAttribute('aria-label', sprintf(__('Page %d', 'softicon-flipbook'), i + 1));
			if (showCover && (0 === i || this.count - 1 === i)) {
				page.dataset.density = 'hard';
			}
			this.pages.push(page);
			this.rendered.push(0);
		}

		this.book = this.doc.createElement('div');
		this.book.className = 'alfb_book';
		this.stage.appendChild(this.book);

		// page-flip goes to one page when the book is narrower than two minWidth pages,
		// single mode caps the book at one page width so that is always true
		// (minWidth above maxWidth makes page-flip reset maxWidth to 2000)
		const minWidth = 'single' === pageMode ? maxWidth : Math.min(300, maxWidth);

		this.flip = new PageFlip(this.book, {
			size: 'stretch',
			width: 400,
			height: Math.round(400 / ratio),
			minWidth,
			maxWidth,
			minHeight: 100,
			maxHeight,
			usePortrait: 'double' !== pageMode,
			showCover: !!showCover,
			startPage: Math.min(this.count, Math.max(1, startPage || 1)) - 1,
			flippingTime: 700,
			maxShadowOpacity: 0.5,
			mobileScrollSupport: true,
			// the editor canvas is an iframe, page-flip listens for mouse moves on the parent window
			useMouseEvents: !this.editor,
			showPageCorners: !this.editor
		});
		this.flip.loadFromHTML(this.pages);

		// page-flip sets a min-width that overflows small phones
		this.book.style.minWidth = '0px';
		this.book.style.maxWidth = this.bookMaxWidth() + 'px';

		this.flip.on('flip', () => this.onChange());
		this.flip.on('changeOrientation', () => this.onChange());
		this.flip.on('changeState', event => {
			if ('flipping' === event.data && this.sound) {
				playFlip();
			}
		});

		this.toolbar();
		this.watch();

		this.root.classList.add('alfb_ready');
		this.stage.querySelector('.alfb_loading')?.remove();
		// measure again now the spinner is gone, so the first pages render at the real size
		this.refresh();
	}

	bookMaxWidth() {
		const width = this.flip.getSettings().maxWidth;
		return 'single' === this.config.pageMode ? width : width * 2;
	}

	// indexes of the pages currently visible, spreads paired the way page-flip pairs them
	visible() {
		const index = this.flip.getCurrentPageIndex();
		if ('portrait' === this.flip.getOrientation()) {
			return [index];
		}
		if (this.config.showCover && 0 === index) {
			return [0];
		}
		const start = this.config.showCover ? index - ((index + 1) % 2) : index - (index % 2);
		return [start, start + 1].filter(i => i < this.count);
	}

	onChange() {
		const shown = this.visible();
		this.counter.textContent = sprintf(
			/* translators: 1: visible page or pages, 2: total pages */
			__('%1$s / %2$s', 'softicon-flipbook'),
			shown.map(i => i + 1).join('–'),
			this.count
		);
		this.prevBtn.disabled = 0 === Math.min(...shown);
		this.nextBtn.disabled = this.count - 1 === Math.max(...shown);
		this.load(Math.min(...shown));
	}

	// renders pages near the open spread and frees the far ones
	load(center) {
		const order = [];
		for (let step = 0; step <= AHEAD; step++) {
			order.push(center + step);
			if (step) {
				order.push(center - step);
			}
		}
		order.filter(i => i >= 0 && i < this.count).forEach(i => this.ensure(i));

		this.pages.forEach((page, i) => {
			if (Math.abs(i - center) > KEEP && this.rendered[i]) {
				page.replaceChildren();
				this.rendered[i] = 0;
			}
		});
	}

	ensure(index) {
		if ('images' === this.config.source) {
			if (!this.rendered[index]) {
				const image = this.config.images[index];
				const img = this.doc.createElement('img');
				img.src = image.url;
				img.alt = image.alt || '';
				img.decoding = 'async';
				this.pages[index].replaceChildren(img);
				this.rendered[index] = 1;
			}
			return;
		}

		const width = this.targetWidth();
		// already sharp enough, re-render only when the page grew a lot (fullscreen)
		if (this.rendered[index] && this.rendered[index] >= width * 0.8) {
			return;
		}
		this.rendered[index] = width;
		this.queue = this.queue.then(() => this.renderPage(index, width)).catch(() => {
			this.rendered[index] = 0;
		});
	}

	targetWidth() {
		const rect = this.flip.getBoundsRect();
		const dpr = Math.min(this.win.devicePixelRatio || 1, 2);
		return Math.ceil((rect ? rect.pageWidth : 400) * dpr);
	}

	async renderPage(index, width) {
		if (this.destroyed || this.rendered[index] !== width) {
			return;
		}
		const page = await this.pdf.getPage(index + 1);
		const viewport = page.getViewport({ scale: width / page.getViewport({ scale: 1 }).width });

		const canvas = this.doc.createElement('canvas');
		canvas.width = Math.floor(viewport.width);
		canvas.height = Math.floor(viewport.height);
		await page.render({ canvas, viewport }).promise;
		page.cleanup();

		// skip if the page was freed or re-queued while rendering
		if (!this.destroyed && this.rendered[index] === width) {
			this.pages[index].replaceChildren(canvas);
		}
	}

	button(name, label, onClick) {
		const button = this.doc.createElement('button');
		button.type = 'button';
		button.className = `alfb_btn alfb_btn_${name}`;
		button.setAttribute('aria-label', label);
		button.title = label;
		button.innerHTML = icons[name];
		button.addEventListener('click', onClick);
		return button;
	}

	toolbar() {
		const bar = this.doc.createElement('div');
		bar.className = 'alfb_toolbar';

		this.prevBtn = this.button('prev', __('Previous page', 'softicon-flipbook'), () => this.flip.flipPrev());
		this.nextBtn = this.button('next', __('Next page', 'softicon-flipbook'), () => this.flip.flipNext());

		this.counter = this.doc.createElement('span');
		this.counter.className = 'alfb_counter';
		this.counter.setAttribute('aria-live', 'polite');

		const nav = this.doc.createElement('div');
		nav.className = 'alfb_nav';
		nav.append(this.prevBtn, this.counter, this.nextBtn);

		const tools = this.doc.createElement('div');
		tools.className = 'alfb_tools';

		if (this.config.flipSound && !this.editor) {
			const toggle = this.button(this.sound ? 'soundOn' : 'soundOff', __('Page turn sound', 'softicon-flipbook'), () => {
				this.sound = !this.sound;
				toggle.innerHTML = icons[this.sound ? 'soundOn' : 'soundOff'];
				toggle.setAttribute('aria-pressed', this.sound ? 'true' : 'false');
			});
			toggle.setAttribute('aria-pressed', 'true');
			tools.append(toggle);
		}

		if (this.config.showDownload && 'pdf' === this.config.source) {
			const link = this.doc.createElement('a');
			link.className = 'alfb_btn alfb_btn_download';
			link.href = this.config.pdf;
			link.download = '';
			link.target = '_blank';
			link.rel = 'noopener';
			link.title = __('Download PDF', 'softicon-flipbook');
			link.setAttribute('aria-label', link.title);
			link.innerHTML = icons.download;
			tools.append(link);
		}

		if (this.config.showFullscreen && !this.editor) {
			this.fsBtn = this.button('fullscreen', __('Fullscreen', 'softicon-flipbook'), () => this.toggleFullscreen());
			tools.append(this.fsBtn);
		}

		bar.append(nav, tools);
		this.root.appendChild(bar);
		this.bar = bar;
	}

	toggleFullscreen() {
		const active = this.doc.fullscreenElement === this.root || this.root.classList.contains('alfb_overlay');
		if (active) {
			if (this.doc.fullscreenElement) {
				this.doc.exitFullscreen();
			} else {
				this.setFullscreen(false);
			}
			return;
		}

		// iPhone Safari has no element fullscreen, cover the viewport instead
		if (this.root.requestFullscreen && this.doc.fullscreenEnabled) {
			this.root.requestFullscreen().catch(() => this.setFullscreen(true));
		} else {
			this.setFullscreen(true);
		}
	}

	setFullscreen(on) {
		this.root.classList.toggle('alfb_overlay', on && !this.doc.fullscreenElement);
		this.root.classList.toggle('alfb_is_fullscreen', on);
		if (this.fsBtn) {
			this.fsBtn.innerHTML = icons[on ? 'exitFullscreen' : 'fullscreen'];
		}

		// fit the book to the screen height, then back to the block setting
		const settings = this.flip.getSettings();
		if (on) {
			const room = this.win.innerHeight - (this.bar ? this.bar.offsetHeight : 0) - 32;
			settings.maxWidth = Math.max(100, Math.floor(room * this.ratio));
			settings.maxHeight = room;
		} else {
			settings.maxWidth = this.maxWidth;
			settings.maxHeight = this.config.maxHeight;
		}
		this.book.style.maxWidth = this.bookMaxWidth() + 'px';
		this.refresh();
	}

	refresh() {
		this.flip.update();
		this.onChange();
	}

	on(target, type, handler) {
		target.addEventListener(type, handler);
		this.listeners.push(() => target.removeEventListener(type, handler));
	}

	watch() {
		this.on(this.doc, 'fullscreenchange', () => this.setFullscreen(this.doc.fullscreenElement === this.root));

		if (!this.editor) {
			this.on(this.root, 'keydown', event => {
				if ('ArrowLeft' === event.key) {
					this.flip.flipPrev();
				} else if ('ArrowRight' === event.key) {
					this.flip.flipNext();
				} else if ('Escape' === event.key && this.root.classList.contains('alfb_overlay')) {
					this.setFullscreen(false);
				}
			});
		}

		// the block can change width without a window resize (editor sidebar, columns)
		const Observer = this.win.ResizeObserver;
		if (Observer) {
			let width = this.stage.clientWidth;
			let timer;
			this.observer = new Observer(() => {
				if (this.stage.clientWidth === width) {
					return;
				}
				width = this.stage.clientWidth;
				clearTimeout(timer);
				timer = setTimeout(() => this.refresh(), 120);
			});
			this.observer.observe(this.stage);
		}
	}

	fail(error) {
		this.root.classList.add('alfb_error');
		const message = this.doc.createElement('p');
		message.className = 'alfb_message';

		const url = this.config.pdf ? new URL(this.config.pdf, this.win.location.href) : null;
		const crossOrigin = url && url.origin !== this.win.location.origin;
		message.textContent = crossOrigin
			? __('This PDF is on another website that does not allow it to be shown here. Upload the PDF to your Media Library instead.', 'softicon-flipbook')
			: __('This flipbook could not be loaded.', 'softicon-flipbook');

		this.stage.replaceChildren(message);
		// eslint-disable-next-line no-console
		console.error('SoftIcon Flipbook:', error);
	}

	destroy() {
		this.destroyed = true;
		this.listeners.forEach(off => off());
		this.observer?.disconnect();
		try {
			this.flip?.destroy();
		} catch (e) {
			// page-flip throws if it never finished loading
		}
		this.task?.destroy();
		this.bar?.remove();
		this.book?.remove();
		this.root.classList.remove('alfb_ready', 'alfb_error', 'alfb_overlay', 'alfb_is_fullscreen');
	}
}
