# Third-party notices

The [MIT License](LICENSE) applies to original Mini CRM AI Ops code, not to every dependency or service it uses.

## Laravel-derived application scaffolding

The API was bootstrapped from Laravel application scaffolding. Preserve the upstream Laravel MIT attribution and terms below for Laravel-derived portions. Upstream framework notice: https://github.com/laravel/framework/blob/13.x/LICENSE.md.

MIT License

Copyright (c) Taylor Otwell

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.

## Dependency licenses

`apps/api/composer.lock` and `apps/web/package-lock.json` identify installed dependency versions and their declared licenses. [The audit inventory](docs/dependency-licenses.json) records 114 Composer packages (including development dependencies) and 124 npm package entries (including optional platform packages) from the committed lockfiles on 2026-12-23.

- Composer declarations include MIT, BSD-3-Clause, Apache-2.0 and upstream multi-license alternatives.
- npm declarations include MIT, Apache-2.0, BSD-2-Clause, BSD-3-Clause, ISC, 0BSD and MPL-2.0.
- These declarations belong to the upstream packages. The project MIT license does not replace them, and the inventory is not a substitute for each package's license text or notices.
- No `vendor/`, `node_modules/`, compiled distribution, database export or copied third-party binary is tracked in this repository. Installers retrieve packages under their upstream terms. Preserve their notices if distributing installed dependencies, compiled bundles or container images.
- PostgreSQL, Redis and Nginx are external container dependencies with their own upstream licenses; they are not relicensed under this project's MIT license.

