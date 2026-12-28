# archivesPlugin
Plugin for CollectiveAccess providence allowing tree view both in ajax &amp; separated screen



## Installing

### Pre-requisites

Finding aids in Word and in PDF are produced by the `documentTemplates` plugin (providencePlugins), which
needs LibreOffice for the PDF. Without that plugin the tree, the communicability, the EAD exports and the
retention module work, and the Word and PDF icons are not shown.

## Access rights

Every action of the plugin (tree, lists, EAD exports) requires a logged in
user whose role holds the action **can_use_archives_plugin** ("Can use archives functions").
Give this action to the relevant roles **before** updating the plugin, otherwise the menu entry
disappears and the pages answer with an access denied error.

Records the user is not allowed to read are left out of the tree and of the exports. The Word and PDF icons
also ask for the action **can_use_document_templates** of the `documentTemplates` plugin.

## Configuration

The plugin is **disabled by default**. To enable it, create `conf/local/archives.conf` (not versioned)
with `enabled = 1` and the keys that differ from `conf/archives.conf`. A key written in the local file
replaces the delivered one; `displayTemplate` is replaced as a whole.

**Updating an existing installation**: before the update, copy the current settings to
`conf/local/archives.conf` with `enabled = 1`, otherwise the plugin disappears from the menu. An
installation that is not on the "Musées de France" profile v4 must also keep its own
`displayTemplate` there (the delivered template calls `unitdate`).

The keys of `displayTemplate` are type codes (idno of the `object_types` list).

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

**Tools > Archives > Communicability** lists the records that became communicable and are not published
(with a *Publish* button, except for the records that carry a restriction), the records to be determined, and
the records not communicable yet.

The lists are read from the state stored on the records and fetched page by page (ten records by default,
up to a hundred), without reloading the screen: a click on a column heading sorts the list, and the box under
each heading keeps the records whose column contains the text typed. The tables use DataTables, shipped in
`assets/datatables` (no third-party host). The periodic task only looks at the records whose state may have changed without anybody saving them
(a delay and no state yet, or a date reached): 0.2 s measured on 14,500 records carrying a delay.

`comm_auto_publish = 1` lets the periodic task publish the records that become communicable. It never touches
a record to be determined or a record carrying a restriction. It is off by default: the archivist decides.

The years of each value of the delay list are given by `comm_delays`; the delivered values follow the French
*Code du patrimoine* (immediate, 25, 50, 75, 100, 120 years). Each instance writes its own list.

## Finding aids

| Format | How |
|---|---|
| Word, PDF | the `documentTemplates` plugin, with the template `modeles/instrument_de_recherche.docx` |
| EAD 2002, EAD3 1.1 | the **native data exporter** of CollectiveAccess |

**Word and PDF.** Each row of the tree carries a Word icon and a PDF icon, at every level: fonds, sub-fonds,
series, file, item. They produce the finding aid of that record and of everything that hangs from it. The
same two formats are offered in the left column of the record. The template is a hierarchical list on A4:
name of the system in the header, date and "page X of Y" in the footer, logo of the reports, each record
pushed to the right by its level with an angle before it
(`{{repeat ca_objects descendants=1 indent=0.7cm compact=1}}`). Measured: 3 seconds for 775 records, 108
seconds for the PDF of 28,828 records (1,545 pages).

The template is stored under the name `finding_aid_template` the first time it is needed, open to the record
types of `finding_aid_types`. An establishment then changes it in Word as any other template; the plugin never
overwrites it. The former print view and the PDF made with wkhtmltopdf are gone: in a `displayTemplate` kept
from an older version, `^printButton` is read as the Word icon and `^pdfButton` as the PDF icon.

For EAD, the plugin writes the mapping of each format from its settings (`ead_fields`: EAD element = field),
loads it as an exporter (`idc_archives_ead2002`, `idc_archives_ead3`) and loads it again when the settings
change. The left column of an archive record offers both formats; the file holds the record and everything
that hangs from it (`c01`, `c02`... down to `ead_depth`).

- `ead_country_code`, `ead_agency_code`, `ead_repository_name` identify the institution. EAD3 requires the
  agency (code or name): without it the EAD3 export is refused with a message.
- Dates are written with their normalised form (`normal="1912-03-05/1913-06-12"`), the date of
  communicability as `<accessrestrict type="communicabilite">`.
- A field missing from the data model is left out of the mapping.
- The plugin walks the tree itself and asks the exporter for one record at a time, written to a file as it
  goes: memory stays flat whatever the size of the tree (about 100 MB measured for 2,958 records, against more
  than 1 GB when the exporter was given the whole tree). Count about 15 ms a record.
- **Large trees are written in the background.** Above `ead_background_over` records (1,500 by default,
  about 25 seconds), the export is not written while the user waits: the request is kept, the periodic task of
  CollectiveAccess (`caUtils process-task-queue`, run by cron) writes one document at each run, and the user
  downloads it from **Tools > Archives > EAD exports**, where the progress is shown. A document is kept
  `ead_keep_hours` hours (72 by default) and is only given to the user who asked for it. A request left running
  for more than an hour (a run cut short) is reported as failed. The cron job must leave the run the time it
  needs: 15 ms a record, so about 8 minutes for 30,000 records.
- Components are numbered (`c01`... `c12`) when the tree fits in `ead_depth` levels (12 by default, the most
  EAD 2002 allows), and unnumbered (`c`) otherwise.
- A record the user may not read is left out of the file, with what hangs from it.

Both exports were validated against the official schemas (`ead.xsd` release 20210412, `ead3.xsd` release 1.1.1).

## Retention periods and disposal (optional)

Off by default (`elim_enabled = 0`). When on:

- a **retention rule** (record of `ca_occurrences`) holds a type of document, a number of years and a final fate;
- a record names its type of document by a relationship to a rule; its **due date** (end of its dates plus
  the years of the rule) and its **final fate** are computed and stored on the record;
- **Tools > Archives > Retention periods and disposal** lists the records past their due date. The records ticked go on a
  **disposal slip** (record of `ca_occurrences`), printed with the template `modeles/bordereau_elimination.docx`;
- once the signature of the slip is filled, a button of the slip marks its records as **disposed of**. Their
  records are kept, as a proof.

## Data model

The lists, fields, relationship types and editor blocks these functions read are described in `parametrage/`
(`communicabilite.json`, `eliminations_types.json`, `eliminations.json`). Every code can be changed in the settings.
