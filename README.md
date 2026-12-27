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

## Communicability

Each archive record can carry a **delay** chosen in a list. The plugin computes and stores on the record:

- the **date** at which it may be communicated: latest end date of the record, plus the delay, plus one day
  (end 31/12/1950 and 75 years give 01/01/2026);
- its **state**: not communicable, communicable, or *to be determined* when the record has a delay but no end date.

A **corrected date**, filled with its reason, replaces the computed one. State and date are computed again each
time a record is saved, and by the periodic task (a date reached changes a state without anybody saving).

**Tools > Communicability of archives** lists the records that became communicable and are not published
(with a *Publish* button, except for the records that carry a restriction), the records to be determined, and
the records not communicable yet.

`comm_auto_publish = 1` lets the periodic task publish the records that become communicable. It never touches
a record to be determined or a record carrying a restriction. It is off by default: the archivist decides.

The years of each value of the delay list are given by `comm_delays`; the delivered values follow the French
*Code du patrimoine* (immediate, 25, 50, 75, 100, 120 years). Each instance writes its own list.

## Finding aids

| Format | How |
|---|---|
| PDF | the print templates of this plugin (`printTemplate`) |
| Word | the `documentTemplates` plugin, with the template `modeles/instrument_de_recherche.docx`: a table row repeated over the descendants of the record, `{{repeat ca_objects descendants=1}}` |
| EAD 2002, EAD3 1.1 | the **native data exporter** of CollectiveAccess |

For EAD, the plugin writes the mapping of each format from its settings (`ead_fields`: EAD element = field),
loads it as an exporter (`idc_archives_ead2002`, `idc_archives_ead3`) and loads it again when the settings
change. The left column of an archive record offers both formats; the file holds the record and everything
that hangs from it (`c01`, `c02`... down to `ead_depth`).

- `ead_country_code`, `ead_agency_code`, `ead_repository_name` identify the institution. EAD3 requires the
  agency (code or name): without it the EAD3 export is refused with a message.
- Dates are written with their normalised form (`normal="1912-03-05/1913-06-12"`), the date of
  communicability as `<accessrestrict type="communicabilite">`.
- A field missing from the data model is left out of the mapping.
- The export holds every record under the one exported: it is not filtered record by record.

Both exports were validated against the official schemas (`ead.xsd` release 20210412, `ead3.xsd` release 1.1.1).

## Retention periods and disposal (optional)

Off by default (`elim_enabled = 0`). When on:

- a **retention rule** (record of `ca_occurrences`) holds a type of document, a number of years and a final fate;
- a record names its type of document by a relationship to a rule; its **due date** (end of its dates plus
  the years of the rule) and its **final fate** are computed and stored on the record;
- **Tools > Retention periods and disposal** lists the records past their due date. The records ticked go on a
  **disposal slip** (record of `ca_occurrences`), printed with the template `modeles/bordereau_elimination.docx`;
- once the signature of the slip is filled, a button of the slip marks its records as **disposed of**. Their
  records are kept, as a proof.

## Data model

The lists, fields, relationship types and editor blocks these functions read are described in `parametrage/`
(`communicabilite.json`, `eliminations_types.json`, `eliminations.json`). Every code can be changed in the settings.
