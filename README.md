# Mediaflow for TYPO3

Integrates the [Mediaflow](https://www.mediaflow.com) image and video database (DAM) into the TYPO3 backend. Editors can browse their Mediaflow library, import files into TYPO3's File Abstraction Layer (FAL) and embed Mediaflow videos — without leaving TYPO3.

## Features

- **"From Mediaflow" button on media fields** — adds a button to the standard TYPO3 file fields (e.g. *Text & Media*, *Text & Images*, *Image*, *Media*, *Uploads*). Selected files are downloaded, imported into FAL and referenced on the current record.
- **Mediaflow Video content element** — embeds Mediaflow videos via JavaScript or iframe, with optional poster image.
- **Backend module** — *File → Mediaflow* to browse the library and import files directly.
- **Usage reporting** — file usage in TYPO3 is reported back to Mediaflow.

## Requirements

| Extension | TYPO3 | PHP |
|-----------|-------|-----|
| 1.x       | 13.4 LTS | 8.2 – 8.4 |

You also need a Mediaflow account.

## Installation

Install the extension via Composer:

```bash
composer require mediaflowcom/typo3
```

Then set up the extension (database schema, caches):

```bash
vendor/bin/typo3 extension:setup --extension=mediaflow
```

## Configuration

Open **Admin Tools → Settings → Extension Configuration → mediaflow** and enter your API credentials.

| Setting | Required | Description |
|---------|----------|-------------|
| Client ID | yes | Your Mediaflow client ID |
| Client Secret | yes | Your Mediaflow client secret |
| Refresh Token | yes | Your Mediaflow refresh token |
| Locale | no | UI language of the file selector (`en_US`, `de_DE`, `sv_SE`, `no_NB`, `fi_FI`). Default: `en_US` |
| Allowed File Types | no | Comma-separated list of file extensions that can be selected. Default: `jpg,jpeg,tif,tiff,png,mp4,mov,avi` |

Your credentials (client ID, client secret and refresh token) will be issued by Mediaflow. Contact the support for further assitance.

Alternatively, set the values in `config/system/settings.php` or `config/system/additional.php`:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['mediaflow'] = [
    'clientId' => '...',
    'clientSecret' => '...',
    'refreshToken' => '...',
    'locale' => 'en_US',
    'allowedFileTypes' => 'jpg,jpeg,tif,tiff,png,mp4,mov,avi',
];
```

Keep the client secret and refresh token out of version control, e.g. by reading them from environment variables.

## Usage

### Importing files into media fields

1. Edit a content element with a media field (e.g. *Text & Media*).
2. Click **From Mediaflow** below the field.
3. Select a file in the Mediaflow file selector.
4. The file is imported into `fileadmin/mediaflow/` and added as a file reference.
5. Save the record.

### Embedding a video

1. Create a new content element and choose **Mediaflow Video**.
2. Select a video from your Mediaflow library.
3. Choose the embed method and an optional poster image.
4. Save the record.

### Backend module

Open **File → Mediaflow** to browse your library and import files into `fileadmin/mediaflow/`.

## Troubleshooting

- **"Mediaflow is not configured"** — check that client ID, client secret and refresh token are set and valid.
- **File selector does not load** — the file selector is loaded from `mfstatic.com`. Make sure the browser can reach it and that no Content Security Policy or network filter blocks it.
- **Imported files do not show up** — clear the TYPO3 caches and check the `fileadmin/mediaflow/` folder.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
