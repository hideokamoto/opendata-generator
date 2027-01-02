const { execFileSync } = require( 'child_process' );
const { test, expect } = require( '@playwright/test' );

const wp = ( ...args ) =>
	execFileSync( 'npx', [ 'wp-env', 'run', 'cli', 'wp', ...args ], { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } ).trim();

const created = [];
const createPost = ( ...args ) => {
	const id = wp( 'post', 'create', '--porcelain', '--post_status=publish', ...args ).match( /^\d+$/m )[ 0 ];
	created.push( id );
	return id;
};

const openEditor = async ( page, path ) => {
	await page.goto( '/wp-admin/' + path );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/editor' )?.getCurrentPostId() );
	await page.evaluate( () => {
		const { dispatch, select } = window.wp.data;
		if ( select( 'core/edit-post' ).isFeatureActive( 'welcomeGuide' ) ) {
			dispatch( 'core/edit-post' ).toggleFeature( 'welcomeGuide' );
		}
	} );
	await expect( page.getByRole( 'button', { name: /^(Publish|Update|Save)$/ } ).first() ).toBeVisible();
	return page.evaluate( () => window.wp.data.select( 'core/editor' ).getCurrentPostId() );
};

// The canvas is an iframe in recent WordPress versions.
const getCanvas = async ( page ) => {
	await expect( page.locator( 'iframe[name="editor-canvas"], .editor-styles-wrapper' ).first() ).toBeVisible();
	return ( await page.locator( 'iframe[name="editor-canvas"]' ).count() ) ? page.frameLocator( 'iframe[name="editor-canvas"]' ) : page;
};

const waitForSave = ( page ) =>
	page.waitForFunction( () => {
		const editor = window.wp.data.select( 'core/editor' );
		const editPost = window.wp.data.select( 'core/edit-post' );
		return ! editor.isSavingPost() && ! editPost.isSavingMetaBoxes() && ! editor.isEditedPostDirty() && editor.isCurrentPostPublished();
	} );

const publish = async ( page ) => {
	await page.getByRole( 'button', { name: 'Publish', exact: true } ).click();
	await page.getByRole( 'region', { name: 'Editor publish' } ).getByRole( 'button', { name: 'Publish', exact: true } ).click();
	await waitForSave( page );
};

const update = async ( page ) => {
	await page.locator( '.editor-post-publish-button' ).click();
	await waitForSave( page );
};

const openPanel = async ( page ) => {
	const toggle = page.getByRole( 'button', { name: 'OpenData Generator', exact: true } );
	if ( 'true' !== ( await toggle.getAttribute( 'aria-expanded' ) ) ) {
		await toggle.click();
	}
};

const getPublished = async ( page, id ) => {
	const link = await page.evaluate( () => window.wp.data.select( 'core/editor' ).getCurrentPost().link );
	const response = await page.request.get( link + 'odg-jsonld/' );
	expect( response.status(), `JSON-LD of post ${ id }` ).toBe( 200 );
	return ( await response.json() )[ 0 ];
};

test.beforeEach( async ( { page } ) => {
	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( 'admin' );
	await page.locator( '#user_pass' ).fill( 'password' );
	await page.locator( '#wp-submit' ).click();
	await page.waitForURL( '**/wp-admin/**' );
} );

test.afterEach( () => {
	if ( created.length ) {
		wp( 'post', 'delete', '--force', ...created.splice( 0 ) );
	}
} );

test( 'a mapping and the values of a post can be entered in the block editor alone', async ( { page } ) => {
	created.push( String( await openEditor( page, 'post-new.php?post_type=opendata-generator' ) ) );
	const canvas = await getCanvas( page );
	await canvas.getByRole( 'textbox', { name: /title/i } ).first().fill( 'Event' );
	await canvas.getByLabel( 'Custom field', { exact: true } ).fill( 'e2e_name' );
	await canvas.getByLabel( 'Property', { exact: true } ).fill( 'name' );
	await canvas.getByRole( 'button', { name: 'Add row' } ).click();
	await canvas.getByLabel( 'Custom field (2)' ).fill( 'e2e_name' );
	await canvas.getByLabel( 'Property (2)' ).fill( 'performer' );

	await expect( canvas.getByText( 'This custom field is already used in a row above.' ).first() ).toBeVisible();
	expect( await page.evaluate( () => window.wp.data.select( 'core/editor' ).isPostSavingLocked() ) ).toBe( true );

	await canvas.getByLabel( 'Custom field (2)' ).fill( 'e2e_performer' );
	await publish( page );

	const id = await openEditor( page, 'post-new.php' );
	created.push( String( id ) );
	await ( await getCanvas( page ) ).getByRole( 'textbox', { name: /title/i } ).first().fill( 'E2E post' );
	await openPanel( page );
	await page.getByLabel( 'Event: name', { exact: true } ).fill( 'Meetup' );
	await page.getByLabel( 'Event: performer', { exact: true } ).fill( 'Alice' );
	await page.getByRole( 'button', { name: 'Add a value to Event: performer' } ).click();
	await page.getByLabel( 'Event: performer (2)' ).fill( 'Bob' );
	await publish( page );

	expect( await getPublished( page, id ) ).toMatchObject( { '@type': 'Event', name: 'Meetup', performer: [ 'Alice', 'Bob' ] } );

	await openEditor( page, `post.php?post=${ id }&action=edit` );
	await openPanel( page );
	await page.getByRole( 'button', { name: 'Remove value 1 of Event: performer' } ).click();
	await update( page );

	expect( ( await getPublished( page, id ) ).performer ).toBe( 'Bob' );
} );

test( 'a mapping made in the classic editor can be changed', async ( { page } ) => {
	const id = createPost( '--post_type=opendata-generator', '--post_title=Place', '--meta_input={"e2e_hall":"name"}' );
	await openEditor( page, `post.php?post=${ id }&action=edit` );
	const canvas = await getCanvas( page );

	await expect( canvas.getByLabel( 'Custom field', { exact: true } ) ).toHaveValue( 'e2e_hall' );
	await canvas.getByLabel( 'Property', { exact: true } ).fill( 'address' );
	await update( page );

	expect( wp( 'post', 'meta', 'get', id, 'e2e_hall' ) ).toContain( 'address' );
} );

test( 'the Custom Fields panel does not write old values back', async ( { page } ) => {
	createPost( '--post_type=opendata-generator', '--post_title=Event', '--meta_input={"e2e_name":"name"}' );
	const id = createPost( '--post_title=E2E panel', '--meta_input={"e2e_name":"Old","e2e_other":"Other"}' );
	wp( 'user', 'meta', 'update', '1', 'enable_custom_fields', '1' );
	try {
		await openEditor( page, `post.php?post=${ id }&action=edit` );
		await expect( page.locator( '#postcustom input[value="e2e_other"]' ) ).toHaveCount( 1 );
		await openPanel( page );
		await page.getByLabel( 'Event: name', { exact: true } ).fill( 'New' );
		await update( page );

		expect( ( await getPublished( page, id ) ).name ).toBe( 'New' );
	} finally {
		wp( 'user', 'meta', 'delete', '1', 'enable_custom_fields' );
	}
} );
