# Gravity Forms External Data Fields Plugin


This plugin is used by authenticated forms that pre-populate field data. It connects to our DataAPI to provide student or employee information for the logged in user.

### Requirements

+   PHP 8.x
+   WordPress 6.x
+   Gravity Forms 2.5+ (form settings UI)
+   BC Data API

### Configuration

Add Data API credentials (and any optional overrides) as constants in `wp-config.php`, **above** the line `/* That's all, stop editing! */`.

#### Required

```php
define( 'GFEDF_DATA_API_URL', 'https://example.com/api/' ); // base URL with trailing slash
define( 'GFEDF_DATA_API_CLIENT_ID', 'your-client-id' );
define( 'GFEDF_DATA_API_CLIENT_KEY', 'your-client-key' );
```

#### Optional overrides

| Constant | Default | Description |
|---|---|---|
| `GFEDF_RESTRICT_ATTR` | `allow` | Deprecated shortcode restriction attribute name (prefer Form Settings) |
| `GFEDF_RESTRICT_FAIL_REDIRECT_ATTR` | `failure_redirect_url` | Deprecated shortcode attribute for redirect when restriction fails (prefer Form Settings) |
| `GFEDF_DEFAULT_REDIRECT_URL` | `""` | Default redirect URL if none is set on the form or shortcode (same site, or any `bellevuecollege.edu` host/subdomain; uses `wp_validate_redirect`, homepage fallback) |
| `GFEDF_DATA_API_STUB_EMP` | `employee/%s` | Employee endpoint path stub |
| `GFEDF_DATA_API_STUB_STU` | `student/%s` | Student endpoint path stub |
| `GFEDF_DATA_API_STUB_AUTH` | `auth/login` | Auth/login endpoint path stub |
| `GFEDF_DATA_API_TOKEN_OPTION_NAME` | `gfedf_dataapi_token` | Transient key for the encrypted API token |
| `GFEDF_DATA_API_TOKEN_TTL` | `HOUR_IN_SECONDS` | TTL in seconds for the encrypted API token transient |
| `GFEDF_DATA_API_SSLVERIFY` | `true` | Whether SSL is verified on Data API requests |
| `GFEDF_ENABLE_DEBUG_LOG` | `false` | Enable plugin debug messages via `error_log` |

SSL verification defaults to `true`. Set `GFEDF_DATA_API_SSLVERIFY` to `false` only for broken local/dev certificates:

```php
define( 'GFEDF_DATA_API_SSLVERIFY', false );
```

Debug logging defaults to off. Enable it in `wp-config.php` when troubleshooting:

```php
define( 'GFEDF_ENABLE_DEBUG_LOG', true );
```

The Data API bearer token is stored encrypted with libsodium `secretbox` (XSalsa20-Poly1305), using a key derived from `wp_salt( 'auth' )`, in a WordPress transient that expires after the configured TTL.

#### Migrating from `config.php`

If you previously used a plugin-root `config.php` copied from `config-sample.php`, move those values into the corresponding `GFEDF_*` constants in `wp-config.php`, then delete the plugin `config.php` file.

### Usage

This plugin consists of a few pieces. First, the Gravity Forms form you wish to prepopulate data in must require the user to be logged in. This can be done in the Form Settings. Gravity Forms also provides a space to specify a login message.  Here is where you can use a short code to add a link to the default WordPress login (which will in turn redirect to the current login method specified for the WordPress install, i.e. SAML).  This shortcode also allows you to specify a class attribute with value to style the generated link (e.g. style it as a button).

#### Shortcode examples

##### Unstyled login link
```
Log in to continue. [gfedf_redirect_to_login]
```

##### Styled login link

```
Log in to continue. [gfedf_redirect_to_login class="btn btn-primary"]
```

#### Autofill parameters

To pre-populate a Gravity Forms field, open the field in the Form Editor, go to the **Advanced** tab, enable **Allow field to be populated dynamically**, and enter one of the parameter names below.

| Parameter | Description | Student | Employee |
|---|---|---|---|
| `bc_sid` | Student/employee ID (EMPLID) | ✓ | ✓ |
| `bc_first_name` | First name | ✓ | ✓ |
| `bc_last_name` | Last name | ✓ | ✓ |
| `bc_email` | Email address | ✓ | ✓ |
| `bc_dayphone` | Daytime phone | ✓ | ✓ (uses employee phone) |
| `bc_evephone` | Evening phone | ✓ | — |

Student data is preferred when the logged-in user has a student record; otherwise employee data is used (except `bc_evephone`, which is student-only).

These fields are editable starting values. After submit, the plugin adds a Gravity Forms entry note with the signed-in user's college record (SID, name, email, phones). If the posted `bc_sid` or `bc_email` differs from that record, a second warning note is added. Posted field values are not overwritten.

#### Employee-only forms

**Preferred:** In the Gravity Forms form editor, open **Form Settings**. Under **Bellevue College External Data Fields (Login Control)**:

1. Enable **Restrict to employees**.
2. Optionally set **Failure redirect URL** (full `https://…` URL or a site-relative path like `/page/`). Same site, or any `bellevuecollege.edu` host; uses `wp_validate_redirect` (homepage fallback if rejected).

The restriction travels with the form ID, so it applies wherever the form is embedded (shortcode, block, or otherwise). Non-employees are redirected when the college lookup completes, or blocked if no redirect URL is set. Editor / block-editor preview does not require a Data API record for the signed-in staff user.

**Deprecated (dual-read):** The shortcode attribute `allow="employees"` (or `GFEDF_RESTRICT_ATTR`) and optional `failure_redirect_url` still work during migration. Using the shortcode logs a deprecation notice with the page URL and form ID(s). Prefer Form Settings for new forms and when updating existing ones.

Shortcode-only restriction still only applies when that shortcode is present in the page content (not widgets/theme PHP alone). Once a form uses Form Settings, cross-page and block embeds are covered.

Disable the Gravity Forms Partial Entries add-on on employee-restricted or `bc_*` forms. Partial saves can store data before this plugin's gate runs.

##### Migration path

Do these in order. Steps 1–2 are for anyone maintaining forms. Steps 3–4 are for plugin maintainers after the forms are migrated.

1. **Use Form Settings for anything you touch**  
   When you create or edit an employee-only form, turn on **Restrict to employees** there (and set a failure redirect if you need one). You can leave old `allow="employees"` shortcodes alone for now—they still work—but new work should not add them. If a shortcode restriction is still in use, the plugin logs a deprecation notice with the page and form.

2. **Move remaining shortcode restrictions onto the form**  
   Search the site for `allow="employees"` (and `failure_redirect_url` on those shortcodes). For each form: enable the Form Setting, copy any failure redirect into Form Settings, then remove the attributes from the shortcode. Once that is done, the same form stays restricted whether you embed it with a shortcode or a block.

3. **Delete the shortcode restriction code**  
   When no pages rely on `allow="employees"` anymore, remove the legacy shortcode restriction class (`classes/legacyShortcodeEmployeeRestriction.php`), its hooks/call sites in `gravityforms-external-data-fields.php`, and any `GFEDF_RESTRICT_ATTR` / `GFEDF_RESTRICT_FAIL_REDIRECT_ATTR` defines in `wp-config.php`. Wait until migration is finished—taking this out too early would leave shortcode-only pages open.

4. **Simplify how the plugin loads college data**  
   Today the plugin looks at page content early to decide whether to call the Data API. After step 3, change that so data loads when Gravity Forms actually displays or fills the form. Employee checks then stay on the form itself (show a message or redirect when the form runs; still block bad submits). You can also drop the helpers that only exist to find form IDs by parsing the page.

More detail: [Plugin Functionality wiki](https://github.com/BellevueCollege/gravityforms-external-data-fields/wiki/Plugin-Functionality).
