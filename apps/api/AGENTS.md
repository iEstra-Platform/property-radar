# API engineering instructions

The root ../../AGENTS.md contains the permanent platform requirements and applies here.

Use PHP 8.5 and Laravel 13 conventions. Domain code lives in app/Modules; shared technical infrastructure lives in app/Support. Cross-module writes must use owning module actions. All API business routes require appropriate server authorization and request validation. Tests use PostgreSQL/PostGIS; run Horizon and integration tests in Linux containers. Run Pint and Larastan after PHP changes.

This replaces the generated Laravel skeleton bootstrap instructions. Framework-specific optional agent packages are not required for platform operation.
