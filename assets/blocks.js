/* Zingira Canopy · editor blocks for the partners strip and the events list */
(function (wp) {
	if (!wp || !wp.blocks) { return; }
	var el = wp.element.createElement, SSR = wp.serverSideRender, IC = wp.blockEditor.InspectorControls;
	var C = wp.components;
	function make(name, title, desc, fields) {
		wp.blocks.registerBlockType(name, {
			apiVersion: 2, title: title, description: desc, category: 'widgets', icon: 'groups',
			attributes: fields.reduce(function (o, f) { o[f[0]] = { type: f[2], default: f[3] }; return o; }, {}),
			edit: function (p) {
				return el('div', wp.blockEditor.useBlockProps(),
					el(IC, null, el(C.PanelBody, { title: 'Settings' }, fields.map(function (f) {
						return f[2] === 'number'
							? el(C.RangeControl, { key: f[0], label: f[1], min: 1, max: 12, value: p.attributes[f[0]], onChange: function (v) { var a = {}; a[f[0]] = v; p.setAttributes(a); } })
							: el(C.TextControl, { key: f[0], label: f[1], value: p.attributes[f[0]], onChange: function (v) { var a = {}; a[f[0]] = v; p.setAttributes(a); } });
					}))),
					el(SSR, { block: name, attributes: p.attributes, EmptyResponsePlaceholder: function () { return el('p', { style: { padding: '12px', border: '1px dashed #ccc' } }, title + ': nothing to show yet. Entries switched on in My Canopy appear here.'); } }));
			},
			save: function () { return null; }
		});
	}
	make('zingira-canopy/partners', 'Canopy partners and supporters', 'Partners and supporters switched on in My Canopy.', [['title', 'Heading', 'string', 'Partners and supporters']]);
	make('zingira-canopy/events', 'Canopy upcoming events', 'Public Seedling to Canopy events from My Canopy.', [['title', 'Heading', 'string', 'Upcoming events'], ['limit', 'How many events', 'number', 4]]);
})(window.wp);
