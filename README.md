# OpenData Generator v3.0.3

WordPress plugin for generating JSON-LD (Linked Open Data) from custom fields.

## About

This plugin generates JSON-LD files from WordPress custom fields, making it easy to publish structured open data from your WordPress site.

## Features

- ✅ Generate JSON-LD from WordPress custom fields
- ✅ Support for Schema.org vocabulary (default)
- ✅ Support for custom RDF schemas
- ✅ Query filtering using WP_Query parameters
- ✅ Support for @graph parameter for multiple schemas
- ✅ Admin interface for schema and mapping management
- ✅ Security: Input sanitization and validation
- ✅ Internationalization ready

## Installation

1. Download the ZIP file
2. Install as a WordPress plugin via the admin panel
3. Activate the plugin
4. The plugin will start outputting JSON-LD data

## Usage

### Accessing JSON-LD Data

- All posts: `http://[your-domain]/odg-jsonld/`
- Single post or page: `http://[your-domain]/[post-url]/odg-jsonld/`
- Context definition: `http://[your-domain]/odg-jsonld-context/`

### Filtering Posts

You can filter posts using WP_Query parameters via the `filter` parameter:

```
http://[your-domain]/odg-jsonld/?filter[cat]=1&filter[posts_per_page]=10
```

#### Available Filter Parameters

Secure whitelist of allowed parameters:

- `posts_per_page` (10 by default), `paged`, `post_type` (public post types only)
- `cat`, `category_name`, `tag`, `tag_id`
- `author`, `author_name`
- `year`, `monthnum`, `day`, `hour`, `minute`, `second`
- `name`, `pagename`, `page_id`, `p`
- `order`, `orderby`
- `s` (search), `exact`, `sentence`

For detailed parameter information, see [WP_Query documentation](https://developer.wordpress.org/reference/classes/wp_query/).

### Setting Up Schemas

1. Go to **OpenData Generator > Schema Settings** in WordPress admin
2. Add vocabulary name and IRI (e.g., "schema" → "http://schema.org/")
3. Save settings

Default: Schema.org (`http://schema.org/`)

Names without a prefix, such as `Event` or `name`, belong to the first vocabulary in the list.

### Creating Mappings

1. Go to **OpenData Generator > Create Mapping**
2. Set the title as the @type (e.g., "Event", "Place")
3. Add one row per property. Enter the custom field of your posts and the property to publish it under (e.g., `schema:name` → `name`, or `writer` → `dc:creator`)

If your site uses the classic editor, add each row in the **Custom Fields** box. The name is the custom field, and the value is the property.

### Entering Values

In the block editor, open the **OpenData Generator** panel in the post sidebar. It has an input for every mapped custom field. Select **Add value** to publish several values.

### Output

With the mapping `schema:name` → `name`, a post whose custom field `schema:name` is `My Event Title` generates:
```json
[
  {
    "name": "My Event Title",
    "@type": "Event",
    "@id": "http://your-site.com/my-event/",
    "@context": "http://your-site.com/odg-jsonld-context/"
  }
]
```

- A custom field with several values becomes an array.
- A post that matches several mappings gets one node per mapping in `@graph`. Each node has the IRI `[post URL]#mapping-[mapping ID]`.

## Configuration

### Admin Panel

The plugin adds a menu item **OpenData Generator** with the following subpages:

- **Dashboard**: Overview and instructions
- **Schema Settings**: Configure RDF vocabularies
- **Mapping List**: View all field mappings
- **Create Mapping**: Create new field mapping

## Security

- ✅ Input sanitization and validation
- ✅ Nonce verification for admin actions
- ✅ Whitelist-based query parameter filtering
- ✅ XSS prevention
- ✅ SQL injection prevention

## Development

### Running Tests

```bash
npm ci
npm run test:setup
npm test
npm run test:http
npx playwright install chromium
npm run test:e2e
```

`npm test` runs PHPUnit, which also converts the output to RDF and compares the triples. `npm run test:http` requests the endpoints of the running site. `npm run test:e2e` creates a mapping and a post in the block editor of the running site.

### Requirements

- WordPress 5.9 or higher (tested up to 7.2)
- PHP 7.4 or higher

## Examples

### Events

Mapping `Event`: `schema:name` → `name`, `schema:startDate` → `startDate`, `schema:location` → `location`

Custom fields of the post:
- `schema:name` → "WordPress Meetup Tokyo"
- `schema:startDate` → "2024-01-15"
- `schema:location` → "Tokyo, Japan"

Output:
```json
[
  {
    "name": "WordPress Meetup Tokyo",
    "startDate": "2024-01-15",
    "location": "Tokyo, Japan",
    "@type": "Event",
    "@id": "http://your-site.com/wordpress-meetup-tokyo/",
    "@context": "http://your-site.com/odg-jsonld-context/"
  }
]
```

## License

GPL v2 or later. See LICENSE.md for details.

## Changelog

### 3.1.0
- Fixed: names without a prefix were lost when the JSON-LD was converted to RDF, unless exactly one vocabulary was saved
- Fixed: `[post-url]/odg-jsonld/` returned every post with status 404. It now returns that post or page
- Fixed: only the first value of a custom field with several values was published
- Fixed: posts without mapped values used up places in the list
- Added the `paged` filter
- Added block editor support: mappings have their own form, and posts have a sidebar panel for the mapped custom fields
- Added an `@id` to each node of `@graph`

### 3.0.4
- Fixed a PHP deprecation notice on the Schema Settings screen before any vocabulary is saved (PHP 8.1 and later)
- Tested up to WordPress 7.2

### 3.0.3
- Security: the JSON-LD endpoint returns only published, non-password-protected posts of public post types
- Security: whitelisted and sanitized query filters, capability and nonce checks for settings
- Bug fixes for @graph and @type handling, mappings beyond the 10th, context IRI escaping
- Added error handling and tests
- Added uninstall cleanup (multisite aware)
- Requires WordPress 5.9 / PHP 7.4, tested up to WordPress 7.1

### 3.0.2
- Fix activation error

### 3.0.0
- Full remake
- Support @graph parameter
- Support Schema Mapping page
- Only show root content

### 2.0.0
- Remake (no backward compatibility with v1)

### 1.5
- Support WP_Query parameters

### 1.0
- Initial release

## Support

For issues and feature requests, please visit:
https://github.com/hideokamoto/opendata-generator/

## Author

Hidetaka Okamoto
- Website: http://wp-kyoto.net/
- GitHub: https://github.com/hideokamoto/
