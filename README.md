# archivesPlugin
Plugin for CollectiveAccess providence allowing tree view both in ajax &amp; separated screen



## Installing

### Pre-requisites

PDF export uses **wkhtmltopdf** (HTML to PDF) and **pdfunite** (poppler-utils, to prepend
attached PDFs). phantomjs and pdftk are no longer used. Under Debian :

```bash
apt install --no-install-recommends wkhtmltopdf poppler-utils
```

The wkhtmltopdf path is read from providence's `external_applications.conf`
(`wkhtmltopdf_app`), with `/usr/bin/wkhtmltopdf` as fallback.

Web fonts imported from Google Fonts are stripped from the PDF only : wkhtmltopdf draws
them as vector paths, which leaves the PDF without any searchable or copyable text. The PDF
uses the system sans-serif font instead (DejaVu Sans on Debian). The HTML print view is
unchanged.

## Access rights

Every action of the plugin (tree, print view, PDF generation and PDF download) requires a logged in
user whose role holds the action **can_use_archives_plugin** ("Can use archives functions").
Give this action to the relevant roles **before** updating the plugin, otherwise the menu entry
disappears and the pages answer with an access denied error.

Records the user is not allowed to read are left out of the tree and cannot be printed or exported.

## Generated PDF

The PDF is written in a private folder of the system temporary directory, outside of the web root,
and sent by the `Download` action after the same checks as above. Nothing is served from
`archives/temp/` anymore:

- the `.htaccess` file of this folder denies any direct access (Apache, when `AllowOverride` allows it) ;
- PDF and HTML files left there by former versions (`<id>.pdf`, `archives_export_pdf_<id>.*`) are deleted
  the next time a PDF is generated ;
- attachments to prepend to an export are still read from `archives/temp/<id>/<n>_<name>.pdf`.

## Configuration

`root_type` takes a type code (idno of the type in the `object_types` list, ex. `fonds`) or a list of
codes. A numeric item id is still accepted for existing configurations.

`locale` takes a locale code (ex. `fr_FR`) : only the labels in this language are listed. A numeric
locale id is still accepted for existing configurations.
