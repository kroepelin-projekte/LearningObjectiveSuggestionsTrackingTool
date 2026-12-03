# Changelog

## [3.3.2]
### Changed
* German intro text: shows the current pass limit of the course's learning objectives instead of a fixed 60 % (placeholder `%s` in `learning_suggestion`; the English text contains no limit): one value if all limits are equal, otherwise a range such as "50–80"; the same for members, non-members and in the page editor

### Notes
* Requires ParticipationCertificate 3.6.2 or newer; with older versions the text shows 60
* A local override of `learning_suggestion` must contain `%s` where the limit should appear (e.g. "mind. %s% pro Thema"); without `%s` the text stays as it is
* Run the plugin update (Administration > Plugins) so the plugin languages are reloaded

## [3.3.1]
### Fixed
* Users who are not members of the configured course (e.g. administrators) see the head of the tracking tool (title, legend, description, headings) instead of nothing; no learning objectives, print button, entry test button or print modal
* Pass limit per row: the dashed line, the grey target area and the bar colour follow each row instead of the pass level of the master course's test: line, percentage and grey target area show the current limit of the objective's qualifying test (e.g. mark schema of a separate test per objective); the bar colour follows the passed status of the user's result, judged by the limit stored with it, so the bar is red until the objective is passed. The section line is only shown if all rows share the same limit; 60 % is used only if the objective has no qualifying test
* Content style buttons: the format is applied to an inner element, so the text colour of the hover format is no longer overridden by the link colour of the skin and the text is not underlined
* The heading of the additional courses is hidden if there are no not suggested learning objectives (still shown in the page editor and in the head for non-members)
* A passed row shows a full green bar (the percentage keeps the real value); a result without points (e.g. a test only started) never counts as passed

### Notes
* Requires ParticipationCertificate 3.6.1 or newer for the pass limit per row; with older versions the rows fall back to the former values

## [3.3.0]
### Changed
* Combined release: contains AN11 (3.1.0) and AN18 (3.2.0)

### Fixed
* Course counter "x of y" in the tracking tool is now translated
* English legend texts translated, typo in the entry test setting label fixed

## [3.2.0]
### Changed
* Certificate print and entry check results are now KS bulky links with icon and text (new language keys `print_certificate_button`, `entry_test_button`; `entry_test` removed)
* Print link always points to `ilias.php` with the current query instead of reusing the request path

### Added
* Edit form: optional content style format for the buttons (property `button_style`, name of a section format of the page's content style). If set, both buttons are rendered as `<a class="ilc_section_<name>">` and take their look from the content style; empty uses the standard ILIAS look (new language keys `button_style`, `button_style_info`, `button_style_invalid`)

### Notes
* After updating, run the plugin update (Administration > Plugins) so the plugin languages are reloaded

## [3.1.0]
### Updated
* Save firstname and lastname in profil data on printing
* The structure of the options in modal box

## [3.0.0]
### Updated
* Plugin for release_11 updated

### Notes
* After updating, run `composer du` so the ilCtrl artifact is rebuilt (the `create` command then requires a CSRF token)

## [2.2.0]
### Added
* Not suggested courses in tracking tool
* Initial test results link in tracking tool
* Button for printing certificate(s)
* New configuration setting for displaying initial test
