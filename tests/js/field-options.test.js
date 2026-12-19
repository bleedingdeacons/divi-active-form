import { describe, it, expect } from 'vitest';
import { conditionSummary, emptyLabel, fieldFromAttrs, hasRemoteOptions, optionsQuery, postTypeSummary, parseStaticOptions, sanitizeName } from '../../assets/src/builder/field-options';

const attrs = ( label, advanced ) => ( {
	fieldItem: {
		innerContent: { desktop: { value: label } },
		advanced: Object.fromEntries( Object.entries( advanced ).map( ( [ key, value ] ) => [ key, { desktop: { value } } ] ) ),
	},
} );

// These mirror the PHP tests in tests/php/SchemaTest.php and OptionsTest.php: the
// builder preview must read a field exactly as the front end does.
describe( 'fieldFromAttrs', () => {
	it( 'reads a JSON dropdown', () => {
		expect( fieldFromAttrs( attrs( 'Category', { name: 'category', type: 'json', required: 'on', source: '/wp-json/x', width: '50', labelPosition: 'hidden' } ) ) ).toMatchObject( {
			name: 'category',
			label: 'Category',
			type: 'json',
			required: true,
			width: '50',
			labelPosition: 'hidden',
			source: '/wp-json/x',
			valueKey: 'value',
			labelKey: 'label',
		} );
	} );

	it( 'derives the name from the label and defaults to a text field', () => {
		expect( fieldFromAttrs( attrs( 'Email Address!', { type: 'file' } ) ) ).toMatchObject( { name: 'email_address', type: 'text', width: '100', labelPosition: 'top' } );
		expect( fieldFromAttrs( attrs( 'A', { width: '33', labelPosition: 'right' } ) ) ).toMatchObject( { width: '100', labelPosition: 'top' } );
	} );

	it( 'falls back to the module.json defaults, as Divi does on the server', () => {
		expect( fieldFromAttrs( undefined ) ).toMatchObject( {
			name: 'field',
			label: 'Field',
			type: 'text',
			source: '/wp-json/divi-active-form/v1/example-options',
			emptyLabel: '',
		} );
		expect( parseStaticOptions( fieldFromAttrs( undefined ).options ).map( ( o ) => o.label ) ).toEqual( [ 'Small', 'Medium', 'Large' ] );
	} );
} );

describe( 'sanitizeName', () => {
	it( 'never yields a protected (underscore) meta key', () => {
		expect( sanitizeName( '_edit_lock' ) ).toBe( 'edit_lock' );
		expect( sanitizeName( '__-x' ) ).toBe( 'x' );
	} );
} );

describe( 'parseStaticOptions', () => {
	it( 'parses value|label lines and bare labels, in order, without repeats', () => {
		expect( parseStaticOptions( '10|Ten\r\n\n  Plain  \n2|Two\n10|Duplicate' ) ).toEqual( [
			{ value: '10', label: 'Ten' },
			{ value: 'Plain', label: 'Plain' },
			{ value: '2', label: 'Two' },
		] );
	} );
} );

describe( 'optionsQuery and emptyLabel', () => {
	it( 'sends the source and keys to the preview endpoint', () => {
		const field = fieldFromAttrs( attrs( 'G', { type: 'json', source: '/wp-json/wp/v2/categories?per_page=100', labelKey: 'name' } ) );

		expect( new URLSearchParams( optionsQuery( field ) ).get( 'source' ) ).toBe( '/wp-json/wp/v2/categories?per_page=100' );
		expect( new URLSearchParams( optionsQuery( field ) ).get( 'labelKey' ) ).toBe( 'name' );
	} );

	it( 'prefers the first-option text, then the placeholder', () => {
		expect( emptyLabel( { emptyLabel: 'Choose', placeholder: 'p' } ) ).toBe( 'Choose' );
		expect( emptyLabel( { emptyLabel: '', placeholder: 'p' } ) ).toBe( 'p' );
		expect( emptyLabel( { emptyLabel: '', placeholder: '' } ) ).toBe( 'Choose an option' );
	} );
} );

describe( 'Hint settings', () => {
	it( 'reads the hint and its position, defaulting to below', () => {
		const withHint = { ...attrs( 'Email', {} ), hint: { advanced: { text: { desktop: { value: ' Reply only ' } }, position: { desktop: { value: 'above' } } } } };

		expect( fieldFromAttrs( withHint ) ).toMatchObject( { hint: 'Reply only', hintPosition: 'above' } );
		expect( fieldFromAttrs( attrs( 'Email', {} ) ) ).toMatchObject( { hint: '', hintPosition: 'below' } );
	} );
} );

describe( 'Conditional Logic settings', () => {
	it( 'reads the rules and match, and summarises them for the builder', () => {
		const field = fieldFromAttrs( attrs( 'Phone', { visibleRules: 'callback is checked\n\n  size = large  ', visibleMatch: 'any', enabledRules: '' } ) );

		expect( field.visibleRules ).toEqual( [ 'callback is checked', 'size = large' ] );
		expect( field.visibleMatch ).toBe( 'any' );
		expect( field.enabledRules ).toEqual( [] );
		expect( conditionSummary( 'Shown', field.visibleRules, field.visibleMatch ) ).toBe( 'Shown when callback is checked or size = large' );
		expect( conditionSummary( 'Enabled', field.enabledRules, field.enabledMatch ) ).toBe( '' );
	} );
} );

describe( 'ACF Dropdown settings', () => {
	it( 'reads the post type and field, and asks the options endpoint for them', () => {
		const field = fieldFromAttrs( attrs( 'Region', { type: 'acf', acfPostType: 'Project', acfField: 'daf_region' } ) );

		expect( field ).toMatchObject( { type: 'acf', acfPostType: 'project', acfField: 'daf_region' } );
		expect( hasRemoteOptions( field ) ).toBe( true );
		expect( Object.fromEntries( new URLSearchParams( optionsQuery( field ) ) ) ).toEqual( { acfPostType: 'project', acfField: 'daf_region' } );
	} );

	it( 'asks for post IDs when Option Value is Post ID', () => {
		const field = fieldFromAttrs( attrs( 'Project', { type: 'acf', acfPostType: 'project', acfField: 'post_title', acfValue: 'id' } ) );

		expect( field.acfValue ).toBe( 'id' );
		expect( Object.fromEntries( new URLSearchParams( optionsQuery( field ) ) ) ).toEqual( { acfPostType: 'project', acfField: 'post_title', acfValue: 'id' } );
		expect( fieldFromAttrs( attrs( 'Region', { type: 'acf', acfValue: 'slug' } ) ).acfValue ).toBe( 'field' );
	} );

	it( 'asks for nothing until both are set', () => {
		expect( hasRemoteOptions( fieldFromAttrs( attrs( 'Region', { type: 'acf', acfPostType: 'project' } ) ) ) ).toBe( false );
		expect( hasRemoteOptions( fieldFromAttrs( attrs( 'Region', { type: 'text' } ) ) ) ).toBe( false );
	} );
} );

describe( 'Dropdown Options From', () => {
	it( 'treats a Dropdown fed from a JSON source as the JSON type, as the server does', () => {
		expect( fieldFromAttrs( attrs( 'Colour', { type: 'select', optionsFrom: 'json', source: '/x' } ) ).type ).toBe( 'json' );
		expect( fieldFromAttrs( attrs( 'Colour', { type: 'select', optionsFrom: 'list' } ) ).type ).toBe( 'select' );
		expect( fieldFromAttrs( attrs( 'Colour', { type: 'select' } ) ).type ).toBe( 'select' );
		expect( fieldFromAttrs( attrs( 'Colour', { type: 'json', source: '/x' } ) ).type ).toBe( 'json' );
		expect( fieldFromAttrs( attrs( 'Region', { type: 'select', optionsFrom: 'acf', acfPostType: 'project', acfField: 'r' } ) ).type ).toBe( 'acf' );
		expect( fieldFromAttrs( attrs( 'Region', { type: 'acf' } ) ).type ).toBe( 'acf' );
	} );
} );

describe( 'Only If Linked From', () => {
	const groups = { type: 'select', optionsFrom: 'acf', acfPostType: 'tsml_group', acfField: 'post_title', acfValue: 'id' };

	it( 'is sent to the options endpoint and named in the preview once both settings are set', () => {
		const field = fieldFromAttrs( attrs( 'Group', { ...groups, linkedType: 'TSML_Meeting', linkedField: ' group_id ' } ) );

		expect( Object.fromEntries( new URLSearchParams( optionsQuery( field ) ) ) ).toMatchObject( { linkedType: 'tsml_meeting', linkedField: 'group_id' } );
		expect( postTypeSummary( field ) ).toBe( 'post_title on tsml_group, saving post IDs, only if linked from tsml_meeting (group_id)' );
	} );

	it( 'leaves nothing out, and says so, while only one is set', () => {
		const field = fieldFromAttrs( attrs( 'Group', { ...groups, linkedType: 'tsml_meeting' } ) );

		expect( new URLSearchParams( optionsQuery( field ) ).has( 'linkedType' ) ).toBe( false );
		expect( postTypeSummary( field ) ).toContain( 'nothing left out until' );
		expect( postTypeSummary( fieldFromAttrs( attrs( 'Group', groups ) ) ) ).toBe( 'post_title on tsml_group, saving post IDs' );
	} );
} );
