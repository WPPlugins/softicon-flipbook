import { __ } from '@wordpress/i18n';
import { PanelColorSettings } from '@wordpress/block-editor';
import { PanelBody, RangeControl } from '@wordpress/components';

const Style = ({ attributes, setAttributes }) => {
	const { maxHeight, bgColor, toolbarBg, toolbarColor } = attributes;

	return <>
		<PanelBody title={__('Size', 'softicon-flipbook')} initialOpen={true}>
			<RangeControl label={__('Maximum height (px)', 'softicon-flipbook')} help={__('The book keeps the page shape and shrinks to fit smaller screens.', 'softicon-flipbook')} value={maxHeight} onChange={val => setAttributes({ maxHeight: val || 700 })} min={300} max={1400} step={10} __nextHasNoMarginBottom />
		</PanelBody>

		<PanelColorSettings title={__('Colors', 'softicon-flipbook')} initialOpen={false} colorSettings={[
			{ value: bgColor, onChange: val => setAttributes({ bgColor: val || '' }), label: __('Background', 'softicon-flipbook') },
			{ value: toolbarBg, onChange: val => setAttributes({ toolbarBg: val || '' }), label: __('Toolbar background', 'softicon-flipbook') },
			{ value: toolbarColor, onChange: val => setAttributes({ toolbarColor: val || '' }), label: __('Toolbar icons and text', 'softicon-flipbook') }
		]} />
	</>;
};

export default Style;
