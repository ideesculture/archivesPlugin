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

No web font is loaded from a third-party host: the print view and the PDF use the system
sans-serif font, embedded in the PDF with searchable and copyable text.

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

The plugin is **disabled by default**. To enable it, create `conf/local/archives.conf` (not versioned)
with `enabled = 1` and the keys that differ from `conf/archives.conf`. A key written in the local file
replaces the delivered one; `displayTemplate` and `printTemplate` are replaced as a whole.

**Updating an existing installation**: before the update, copy the current settings to
`conf/local/archives.conf` with `enabled = 1`, otherwise the plugin disappears from the menu. An
installation that is not on the "Musées de France" profile v4 must also keep its own
`displayTemplate` and `printTemplate` there (the delivered templates call `unitdate`, `adminbiohist`,
`scopecontent` and `mdf_extent`).

The keys of `displayTemplate` and `printTemplate` are type codes (idno of the `object_types` list).

A record is listed once, whatever the language of its labels: the label in the configured `locale`
is preferred, another preferred label is used when there is none.


`root_type` takes a type code (idno of the type in the `object_types` list, ex. `fonds`) or a list of
codes. A numeric item id is still accepted for existing configurations.

`locale` takes a locale code (ex. `fr_FR`) : only the labels in this language are listed. A numeric
locale id is still accepted for existing configurations.
