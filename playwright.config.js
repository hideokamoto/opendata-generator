const { defineConfig } = require( '@playwright/test' );

module.exports = defineConfig( {
	testDir: './tests/e2e',
	workers: 1,
	timeout: 60000,
	expect: { timeout: 15000 },
	reporter: [ [ 'list' ], [ 'junit', { outputFile: 'test-results/e2e/junit.xml' } ] ],
	outputDir: 'test-results/e2e/output',
	use: {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8888',
		screenshot: 'only-on-failure',
		viewport: { width: 1280, height: 900 },
	},
} );
