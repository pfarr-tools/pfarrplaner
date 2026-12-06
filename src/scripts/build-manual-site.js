/**
 * Build the static handbook website with Zensical.
 *
 * The public result is one Zensical site with three handbook sections in the
 * sidebar. Each handbook is additionally built as a separate Zensical site so
 * mkdocs-exporter can print a complete PDF book. The books are copied into the
 * matching section of the public site.
 */

const { spawn } = require('child_process')
const fs = require('fs')
const path = require('path')

const ROOT = path.resolve(__dirname, '..')
const MANUAL_ROOT = path.resolve(
    process.env.PFARRPLANER_MANUAL_ROOT ||
        (fs.existsSync(path.join(ROOT, '..', 'docs', 'manual'))
            ? path.join(ROOT, '..', 'docs', 'manual')
            : path.join(ROOT, 'manual')),
)
const BUILD_DIR = path.join(ROOT, 'build')
const UNIFIED_BUILD_DIR = path.join(BUILD_DIR, 'manual-site')
const DOCS_SOURCE_DIR = path.join(UNIFIED_BUILD_DIR, 'source')
const PDF_TEMPLATE_DIR = path.join(UNIFIED_BUILD_DIR, 'pdf-templates')
const CONFIG_FILE = path.join(BUILD_DIR, 'mkdocs.handbook.yml')
const SITE_DIR = path.resolve(ROOT, process.env.MANUAL_SITE_DIR || 'build/handbuch-site')
const FONTS_SRC_DIR = path.join(ROOT, 'resources', 'fonts')
const SHARED_SITE_ASSETS_DIR = path.join(MANUAL_ROOT, 'media', 'site')
const SHARED_LICENSE_ASSETS_DIR = path.join(MANUAL_ROOT, 'media', 'licenses')
const OPENAPI_FILE = path.join(ROOT, 'public', 'openapi.json')
const LOCAL_BIN_DIR = path.join(process.env.HOME, '.local/bin')
const ZENSICAL_BIN = process.env.ZENSICAL_BIN
    ? path.resolve(process.env.ZENSICAL_BIN)
    : path.join(LOCAL_BIN_DIR, 'zensical')
const MKDOCS_EXPORTER_BIN = process.env.MKDOCS_EXPORTER_BIN
    ? path.resolve(process.env.MKDOCS_EXPORTER_BIN)
    : path.join(LOCAL_BIN_DIR, 'mkdocs-exporter')

const MANUALS = [
    {
        id: 'benutzerhandbuch',
        sourceDir: path.join(MANUAL_ROOT, 'benutzerhandbuch'),
        title: 'Pfarrplaner Benutzerhandbuch',
        shortTitle: 'Benutzerhandbuch',
        description: 'Hilfe für die tägliche Arbeit im Pfarramt und Gemeindebüro.',
        coverTitle: 'Pfarrplaner\\nBenutzerhandbuch',
        coverSubtitle: 'Hilfe für die tägliche Arbeit im Pfarramt und Gemeindebüro',
        pdfFile: 'benutzerhandbuch.pdf',
    },
    {
        id: 'administratorhandbuch',
        sourceDir: path.join(MANUAL_ROOT, 'administratorhandbuch'),
        title: 'Pfarrplaner Administratorhandbuch',
        shortTitle: 'Administratorhandbuch',
        description:
            'Installation, Betrieb, Updates und Wartung für Administratorinnen und Administratoren.',
        coverTitle: 'Pfarrplaner\\nAdministratorhandbuch',
        coverSubtitle: 'Installation, Betrieb, Updates und Wartung',
        pdfFile: 'administratorhandbuch.pdf',
    },
    {
        id: 'technikhandbuch',
        sourceDir: path.join(MANUAL_ROOT, 'technikhandbuch'),
        title: 'Pfarrplaner Technisches Handbuch',
        shortTitle: 'Technisches Handbuch',
        description: 'Architektur, Entwicklung, Deployment und API-Dokumentation.',
        coverTitle: 'Pfarrplaner\\nTechnisches Handbuch',
        coverSubtitle: 'Architektur, Entwicklung, Deployment und API-Dokumentation',
        pdfFile: 'technikhandbuch.pdf',
    },
]

const MANUAL_FONTS = [
    { filename: 'Sarabun-Light.ttf', weight: 300 },
    { filename: 'Sarabun-SemiBold.ttf', weight: 600 },
]

const CUSTOM_CSS = `
@font-face {
    font-family: 'Sarabun';
    font-weight: 300;
    font-style: normal;
    src: url('fonts/Sarabun-Light.ttf') format('truetype');
}

@font-face {
    font-family: 'Sarabun';
    font-weight: 600;
    font-style: normal;
    src: url('fonts/Sarabun-SemiBold.ttf') format('truetype');
}

:root,
[data-md-color-scheme="default"],
[data-md-color-scheme="slate"] {
    --md-primary-fg-color: #591855;
    --md-primary-fg-color--light: #7d2378;
    --md-primary-fg-color--dark: #3d1039;
    --md-primary-bg-color: #ffffff;
    --md-primary-bg-color--light: rgba(255, 255, 255, 0.7);
    --md-accent-fg-color: #591855;
    --md-accent-fg-color--transparent: rgba(89, 24, 85, 0.1);
    --md-accent-bg-color: #ffffff;
    --md-accent-bg-color--light: rgba(255, 255, 255, 0.7);
}

body,
.md-typeset {
    font-family: 'Sarabun', sans-serif;
    font-weight: 300;
}

.md-typeset h1,
.md-typeset h2,
.md-typeset h3,
.md-typeset h4,
.md-typeset h5,
.md-typeset h6 {
    font-family: 'Sarabun', sans-serif;
    font-weight: 600;
}
`.trimStart()

const PDF_LINK_CSS = `
.manual-pdf-links {
    display: flex;
    gap: .9rem;
    margin-left: auto;
    margin-right: .75rem;
    align-items: center;
    flex-wrap: nowrap;
}

.manual-pdf-links__group {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    white-space: nowrap;
    font-size: .78rem;
    line-height: 1.2;
}

.manual-pdf-links__title {
    color: #ffffff;
}

.manual-pdf-links__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.55rem;
    height: 1.55rem;
    border: 1px solid rgba(255, 255, 255, .45);
    color: #ffffff;
    text-decoration: none;
}

.manual-pdf-links__icon:hover,
.manual-pdf-links__icon:focus {
    background: rgba(255, 255, 255, .12);
}

.manual-pdf-links__icon svg {
    width: .92rem;
    height: .92rem;
    fill: currentColor;
}

@media (max-width: 76.1875em) {
    .manual-pdf-links {
        display: none;
    }
}
`.trimStart()

/**
 * Maskiert einen Wert für die sichere Verwendung als YAML-Zeichenkette.
 */
function yamlString(value) {
    return `'${String(value).replaceAll("'", "''")}'`
}

/**
 * Wandelt einen absoluten Pfad in einen Pfad relativ zur Konfigurationsdatei um.
 *
 * Zensical löst `docs_dir`, `site_dir` und Dateipfade von Plugins relativ zum
 * Konfigurationsverzeichnis auf und akzeptiert keine absoluten Pfade.
 *
 * @param {string} configFile Pfad zur Konfigurationsdatei
 * @param {string} target Pfad, der relativ zur Konfigurationsdatei angegeben werden soll
 * @returns {string} Pfad mit Vorwärtsstrichen relativ zum Konfigurationsverzeichnis
 */
function relativeToConfig(configFile, target) {
    return path.relative(path.dirname(configFile), target).split(path.sep).join('/')
}

/**
 * Erstellt ein Verzeichnis einschließlich aller übergeordneten Verzeichnisse, falls es fehlt.
 */
function ensureDirectory(directory) {
    fs.mkdirSync(directory, { recursive: true })
}

/**
 * Entfernt ein Verzeichnis rekursiv und ignoriert nicht vorhandene Pfade.
 */
function removeDirectory(directory) {
    fs.rmSync(directory, {
        recursive: true,
        force: true,
        maxRetries: 10,
        retryDelay: 200,
    })
}

/**
 * Kopiert ein Verzeichnis rekursiv samt Inhalt in ein Zielverzeichnis.
 */
function copyDirectory(source, target) {
    ensureDirectory(target)

    for (const entry of fs.readdirSync(source, { withFileTypes: true })) {
        const sourcePath = path.join(source, entry.name)
        const targetPath = path.join(target, entry.name)

        if (entry.isDirectory()) {
            copyDirectory(sourcePath, targetPath)
            continue
        }

        if (entry.isFile()) {
            fs.copyFileSync(sourcePath, targetPath)
        }
    }
}

/**
 * Setzt die Kapitelüberschrift und nummeriert die Unterüberschriften eines Handbuchkapitels.
 */
function applyManualChapterHeading(content) {
    const match = getTocMatch(content)
    if (!match) return content

    const number = match[1].replace(/\.$/, '')
    const title = match[2].trim()
    const heading = number && !number.startsWith('0') ? `# ${number}. ${title}` : `# ${title}`
    const counters = [0, 0, 0, 0, 0, 0, 0]
    let inFence = false

    return content
        .replace(/^#\s+.*$/m, heading)
        .split('\n')
        .map((line) => {
            if (/^(```|~~~)/.test(line)) {
                inFence = !inFence
                return line
            }

            if (inFence || !number || number.startsWith('0')) return line

            const matchHeading = line.match(/^(#{2,6})\s+(.*)$/)
            if (!matchHeading) return line

            const level = matchHeading[1].length
            const headingText = matchHeading[2]

            counters[level] += 1
            for (let index = level + 1; index < counters.length; index += 1) {
                counters[index] = 0
            }

            const subNumbers = [number]
            for (let index = 2; index <= level; index += 1) {
                if (counters[index] > 0) subNumbers.push(String(counters[index]))
            }

            return `${matchHeading[1]} ${subNumbers.join('.')}. ${headingText}`
        })
        .join('\n')
}

/**
 * Ergänzt eine Markdown-Seite um das Front-Matter-Opt-in für den PDF-Export.
 *
 * mkdocs-exporter erzeugt nur für Seiten mit diesem Opt-in ein eigenes PDF;
 * diese Seiten gehen anschließend als Kapitel in das PDF-Book ein.
 *
 * @param {string} content Markdown-Quelltext der Seite
 * @returns {string} Quelltext mit vorangestelltem Front Matter
 */
function prependPdfFrontMatter(content) {
    return ['---', 'exporter:', '  pdf:', '    enabled: true', '---', '', content].join('\n')
}

/**
 * Kopiert die Handbuchquellen und passt Markdown-Kapitelüberschriften an.
 *
 * @param {string} source Quellverzeichnis des Handbuchs
 * @param {string} target Zielverzeichnis im Build
 * @param {{ withPdfFrontMatter?: boolean }} options Optionales PDF-Opt-in für alle Seiten
 */
function copyManualSource(source, target, options = {}) {
    ensureDirectory(target)
    const { withPdfFrontMatter = false } = options

    for (const entry of fs.readdirSync(source, { withFileTypes: true })) {
        const sourcePath = path.join(source, entry.name)
        const targetPath = path.join(target, entry.name)

        if (entry.isDirectory()) {
            copyManualSource(sourcePath, targetPath, options)
            continue
        }

        if (!entry.isFile()) continue

        if (entry.name.endsWith('.md')) {
            const content = applyManualChapterHeading(fs.readFileSync(sourcePath, 'utf8'))
            fs.writeFileSync(
                targetPath,
                withPdfFrontMatter ? prependPdfFrontMatter(content) : content,
            )
            continue
        }

        fs.copyFileSync(sourcePath, targetPath)
    }
}

/**
 * Liest die Anwendungsversion aus der package.json.
 */
function getPackageVersion() {
    const packageJson = JSON.parse(fs.readFileSync(path.join(ROOT, 'package.json'), 'utf8'))
    return packageJson.version
}

/**
 * Liefert das aktuelle Datum im deutschen Format für Europe/Berlin.
 */
function getBuildDate() {
    return new Intl.DateTimeFormat('de-DE', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: 'Europe/Berlin',
    }).format(new Date())
}

/**
 * Vergleicht zwei Kapitelnummern numerisch für die Sortierung.
 */
function compareChapterNumbers(left, right) {
    const leftParts = left.split('.').map((part) => Number(part))
    const rightParts = right.split('.').map((part) => Number(part))
    const length = Math.max(leftParts.length, rightParts.length)

    for (let index = 0; index < length; index += 1) {
        /** Numerische Differenz des aktuellen Kapitelnummernsegments. */
        const diff = (leftParts[index] || 0) - (rightParts[index] || 0)
        if (diff !== 0) return diff
    }

    return 0
}

/**
 * Ermittelt die Inhaltsverzeichnis-Markierung am Anfang eines Handbuchkapitels.
 */
function getTocMatch(content) {
    return content.match(/\[\/\/\]: # \(TOC: ((?:\d+\.)*)\s*(.*?)\)/)
}

/**
 * Ermittelt und sortiert die Kapitel eines Handbuchs anhand ihrer Nummerierung.
 */
function getManualChapters(sourceDir) {
    return fs
        .readdirSync(sourceDir)
        .filter((file) => file.endsWith('.md'))
        .flatMap((file) => {
            const content = fs.readFileSync(path.join(sourceDir, file), 'utf8')
            const match = getTocMatch(content)

            if (!match) return []

            const number = match[1].replace(/\.$/, '')
            const title = match[2].trim()
            const label = number && !number.startsWith('0') ? `${number}. ${title}` : title

            return [
                {
                    number,
                    title: label,
                    file,
                },
            ]
        })
        .sort((left, right) => compareChapterNumbers(left.number, right.number))
}

/**
 * Erzeugt die Startseite mit Weiterleitung zum Benutzerhandbuch.
 */
function makeHomepageContent() {
    return [
        '<meta http-equiv="refresh" content="0; url=benutzerhandbuch/">',
        '<script>window.location.replace("benutzerhandbuch/");</script>',
        '',
        '# Weiterleitung',
        '',
        'Wenn die Weiterleitung nicht automatisch funktioniert, öffnen Sie das [Benutzerhandbuch](benutzerhandbuch/).',
        '',
    ].join('\n')
}

/**
 * Kopiert die gemeinsam genutzten Medien und Lizenzdateien in ein Quellverzeichnis.
 *
 * @param {string} docsDir Zielverzeichnis der Zensical-Quellen
 */
function copySharedAssets(docsDir) {
    const mediaRoot = path.join(docsDir, 'media')
    ensureDirectory(mediaRoot)
    copyDirectory(SHARED_SITE_ASSETS_DIR, path.join(mediaRoot, 'site'))
    copyDirectory(SHARED_LICENSE_ASSETS_DIR, path.join(mediaRoot, 'licenses'))
}

/**
 * Bereitet die vereinheitlichte Zensical-Quellstruktur für alle Handbücher vor.
 */
function prepareUnifiedSource() {
    removeDirectory(UNIFIED_BUILD_DIR)
    ensureDirectory(DOCS_SOURCE_DIR)

    fs.writeFileSync(path.join(DOCS_SOURCE_DIR, 'index.md'), makeHomepageContent())
    copySharedAssets(DOCS_SOURCE_DIR)

    for (const manual of MANUALS) {
        const targetDir = path.join(DOCS_SOURCE_DIR, manual.id)
        copyManualSource(manual.sourceDir, targetDir)
        copyDirectory(path.join(MANUAL_ROOT, 'media'), path.join(targetDir, 'media'))

        if (manual.id === 'technikhandbuch' && fs.existsSync(OPENAPI_FILE)) {
            fs.copyFileSync(OPENAPI_FILE, path.join(targetDir, 'openapi.json'))
        }

        fs.writeFileSync(path.join(targetDir, manual.pdfFile), '')
    }

    const stylesheetsDir = path.join(DOCS_SOURCE_DIR, 'stylesheets')
    ensureDirectory(stylesheetsDir)
    fs.writeFileSync(path.join(stylesheetsDir, 'custom.css'), CUSTOM_CSS)
    fs.writeFileSync(path.join(stylesheetsDir, 'header-links.css'), PDF_LINK_CSS)

    const fontsDir = path.join(stylesheetsDir, 'fonts')
    ensureDirectory(fontsDir)
    for (const font of MANUAL_FONTS) {
        fs.copyFileSync(path.join(FONTS_SRC_DIR, font.filename), path.join(fontsDir, font.filename))
    }

    const jsDir = path.join(DOCS_SOURCE_DIR, 'javascripts')
    ensureDirectory(jsDir)
    fs.writeFileSync(path.join(jsDir, 'pdf-links.js'), makePdfLinkScript())
}

/**
 * Erzeugt das JavaScript für die PDF-Download-Links in der Kopfzeile.
 */
function makePdfLinkScript() {
    const links = MANUALS.map((manual) => ({
        label: manual.shortTitle,
        href: `/${manual.id}/${manual.pdfFile}`,
    }))

    return [
        'document.addEventListener("DOMContentLoaded", () => {',
        '  const headerInner = document.querySelector(".md-header__inner");',
        '  if (!headerInner || headerInner.querySelector(".manual-pdf-links")) return;',
        '  const container = document.createElement("nav");',
        '  container.className = "manual-pdf-links";',
        `  const links = ${JSON.stringify(links)};`,
        '  const iconSvg = `<svg viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zm0 2.5L18.5 9H14zM8 13h8v2H8zm0 4h8v2H8zm0-8h5v2H8z"/></svg>`;',
        '  for (const link of links) {',
        '    const group = document.createElement("span");',
        '    group.className = "manual-pdf-links__group";',
        '    const title = document.createElement("span");',
        '    title.className = "manual-pdf-links__title";',
        '    title.textContent = link.label;',
        '    const anchor = document.createElement("a");',
        '    anchor.className = "manual-pdf-links__icon";',
        '    anchor.href = link.href;',
        '    anchor.innerHTML = iconSvg;',
        '    anchor.setAttribute("target", "_blank");',
        '    anchor.setAttribute("rel", "noopener");',
        '    anchor.setAttribute("aria-label", `${link.label} als PDF öffnen`);',
        '    anchor.setAttribute("title", `${link.label} als PDF öffnen`);',
        '    group.appendChild(title);',
        '    group.appendChild(anchor);',
        '    container.appendChild(group);',
        '  }',
        '  const firstOption = headerInner.querySelector(".md-header__option, .md-header__source");',
        '  if (firstOption) {',
        '    headerInner.insertBefore(container, firstOption);',
        '  } else {',
        '    headerInner.appendChild(container);',
        '  }',
        '});',
        '',
    ].join('\n')
}

/**
 * Schreibt das PDF-Stylesheet und die Deckblattvorlage für mkdocs-exporter.
 *
 * Die Schriften werden als Data-URL eingebettet, damit Chromium sie auch beim
 * Drucken lokaler Seiten ohne zusätzliche Dateizugriffsrechte lädt.
 */
function writePdfTemplates() {
    ensureDirectory(PDF_TEMPLATE_DIR)

    /**
     * Erzeugt eine Data-URL für eine eingebettete Schriftdatei.
     */
    const fontDataUrl = (filename) =>
        `data:font/ttf;base64,${fs
            .readFileSync(path.join(FONTS_SRC_DIR, filename))
            .toString('base64')}`

    const pdfStyles = [
        `@font-face {`,
        `    font-family: 'Sarabun';`,
        `    font-weight: 300;`,
        `    font-style: normal;`,
        `    src: url('${fontDataUrl('Sarabun-Light.ttf')}') format('truetype');`,
        `}`,
        ``,
        `@font-face {`,
        `    font-family: 'Sarabun';`,
        `    font-weight: 600;`,
        `    font-style: normal;`,
        `    src: url('${fontDataUrl('Sarabun-SemiBold.ttf')}') format('truetype');`,
        `}`,
        ``,
        `:root {`,
        `    --md-primary-fg-color: #000000;`,
        `    --md-primary-fg-color--light: #333333;`,
        `    --md-primary-fg-color--dark: #000000;`,
        `}`,
        ``,
        `* { font-family: 'Sarabun', sans-serif !important; }`,
        ``,
        `body, p, li, td, th { font-weight: 300; }`,
        ``,
        `h1, h2, h3, h4, h5, h6 {`,
        `    font-weight: 600;`,
        `    color: #000000;`,
        `    border-color: #000000 !important;`,
        `}`,
        ``,
        `hr { border-color: #000000 !important; }`,
        ``,
        `a, a:link, a:visited { color: #591855 !important; }`,
        ``,
        `/* Der Screenshot darf im PDF nicht abgeschnitten werden. */`,
        `img[alt="Gottesdiensteditor: Kasualien"] { display: none !important; }`,
        ``,
        `.manual-cover {`,
        `    padding: 18mm 0 0;`,
        `    text-align: center;`,
        `}`,
        ``,
        `.manual-cover__logo img {`,
        `    width: 45mm;`,
        `    height: auto;`,
        `}`,
        ``,
        `.manual-cover h1 {`,
        `    margin-top: 24mm;`,
        `    font-size: 30pt;`,
        `}`,
        ``,
        `.manual-cover h2 {`,
        `    font-size: 16pt;`,
        `}`,
        ``,
        `.manual-cover__meta {`,
        `    margin-top: 30mm;`,
        `}`,
    ].join('\n')

    fs.writeFileSync(path.join(PDF_TEMPLATE_DIR, 'pdf.css'), pdfStyles)
    fs.writeFileSync(
        path.join(PDF_TEMPLATE_DIR, 'cover.html.j2'),
        [
            '<article class="manual-cover">',
            '    <div class="manual-cover__logo"><img src="/media/site/pfarrplaner.svg" alt="Pfarrplaner"></div>',
            '    <h1>{{ extra.pdf_cover_title | safe }}</h1>',
            '    <h2>{{ extra.pdf_cover_subtitle }}</h2>',
            '    <p class="manual-cover__meta">{{ extra.pdf_copyright }}</p>',
            '</article>',
            '',
        ].join('\n'),
    )
}

/**
 * Baut den Navigationsabschnitt eines Handbuchs für die Zensical-Konfiguration.
 */
function sectionNav(manual, chapters) {
    const lines = [`  - ${yamlString(manual.shortTitle)}:`]

    for (const chapter of chapters.filter((chapter) => chapter.number !== '0')) {
        lines.push(`      - ${yamlString(chapter.title)}: ${manual.id}/${chapter.file}`)
    }

    return lines.join('\n')
}

/**
 * Schreibt die Zensical-Konfiguration für die vereinheitlichte Handbuch-Site.
 */
function writeUnifiedConfig(manualChapters) {
    const navSections = MANUALS.map((manual) => sectionNav(manual, manualChapters[manual.id])).join(
        '\n',
    )
    const docsDir = relativeToConfig(CONFIG_FILE, DOCS_SOURCE_DIR)
    const siteDir = relativeToConfig(CONFIG_FILE, SITE_DIR)

    const config = [
        `site_name: ${yamlString('Pfarrplaner-Handbücher')}`,
        `site_url: ${yamlString('https://handbuch.pfarrplaner.de/')}`,
        `site_description: ${yamlString('Benutzerhandbuch, Administratorhandbuch und technisches Handbuch für Pfarrplaner.')}`,
        'site_author: Christoph Fischer',
        'copyright: Copyright (c) Christoph Fischer. Pfarrplaner steht unter der GNU General Public License Version 3 oder später.',
        `docs_dir: ${yamlString(docsDir)}`,
        `site_dir: ${yamlString(siteDir)}`,
        'use_directory_urls: true',
        'theme:',
        '  name: material',
        '  language: de',
        '  font: false',
        '  variant: classic',
        '  palette:',
        '    - primary: custom',
        '      accent: custom',
        '  logo: media/site/pfarrplaner.svg',
        '  favicon: media/site/favicon.ico',
        '  features:',
        '    - navigation.instant',
        '    - navigation.sections',
        '    - navigation.expand',
        '    - navigation.footer',
        '    - navigation.top',
        '    - search.highlight',
        '    - search.suggest',
        'extra_css:',
        '  - stylesheets/custom.css',
        '  - stylesheets/header-links.css',
        'extra_javascript:',
        '  - javascripts/pdf-links.js',
        'plugins:',
        '  - search',
        'markdown_extensions:',
        '  - admonition',
        '  - attr_list',
        '  - md_in_html',
        '  - sane_lists',
        '  - tables',
        '  - toc:',
        '      permalink: true',
        '  - pymdownx.emoji:',
        '      emoji_index: !!python/name:zensical.extensions.emoji.twemoji',
        '      emoji_generator: !!python/name:zensical.extensions.emoji.to_svg',
        'extra:',
        '  alternate_domains:',
        '    - https://handbuch.planer.pfarr.tools/',
        'nav:',
        navSections,
        '',
    ].join('\n')

    fs.writeFileSync(CONFIG_FILE, config)
}

/**
 * Liefert die Build-Pfade für den PDF-Build eines Handbuchs.
 */
function pdfBuildPaths(manual) {
    const buildDir = path.join(UNIFIED_BUILD_DIR, `pdf-${manual.id}`)
    return {
        buildDir,
        configFile: path.join(buildDir, `mkdocs.${manual.id}.yml`),
        docsDir: path.join(buildDir, 'source'),
        siteDir: path.join(buildDir, 'site'),
    }
}

/**
 * Erzeugt die Startseite des PDF-Builds, die mkdocs-exporter als Einstieg benötigt.
 *
 * @param {object} manual Handbuchdefinition
 * @param {string} manual.shortTitle Kurztitel des Handbuchs
 * @returns {string} Markdown-Quelltext der Startseite
 */
function makePdfHomepageContent(manual) {
    return [`# ${manual.shortTitle}`, '', `PDF-Quelle für das ${manual.shortTitle}.`, ''].join('\n')
}

/**
 * Bereitet die Zensical-Quellen für den PDF-Build eines Handbuchs vor.
 *
 * Jede Kapitelseite erhält ein Front-Matter-Opt-in, damit mkdocs-exporter sie
 * in das PDF-Book aufnimmt.
 *
 * @param {object} manual Handbuchdefinition
 * @param {object} paths Build-Pfade des Handbuchs
 * @param {string} paths.docsDir Quellverzeichnis des PDF-Builds
 */
function preparePdfSource(manual, paths) {
    ensureDirectory(paths.docsDir)
    copyManualSource(manual.sourceDir, paths.docsDir, { withPdfFrontMatter: true })
    fs.writeFileSync(path.join(paths.docsDir, 'index.md'), makePdfHomepageContent(manual))
    fs.writeFileSync(path.join(paths.docsDir, manual.pdfFile), '')

    copyDirectory(path.join(MANUAL_ROOT, 'media'), path.join(paths.docsDir, 'media'))

    const stylesheetsDir = path.join(paths.docsDir, 'stylesheets')
    ensureDirectory(stylesheetsDir)
    fs.writeFileSync(path.join(stylesheetsDir, 'custom.css'), CUSTOM_CSS)

    const fontsDir = path.join(stylesheetsDir, 'fonts')
    ensureDirectory(fontsDir)
    for (const font of MANUAL_FONTS) {
        fs.copyFileSync(path.join(FONTS_SRC_DIR, font.filename), path.join(fontsDir, font.filename))
    }

    if (manual.id === 'technikhandbuch' && fs.existsSync(OPENAPI_FILE)) {
        fs.copyFileSync(OPENAPI_FILE, path.join(paths.docsDir, 'openapi.json'))
    }
}

/**
 * Schreibt die Zensical-Konfiguration für den PDF-Build eines Handbuchs.
 *
 * Zensical ignoriert die `exporter`-Plugin-Konfiguration beim Site-Build;
 * mkdocs-exporter liest sie anschließend, um das PDF-Book zu drucken.
 *
 * @param {object} manual Handbuchdefinition
 * @param {object[]} chapters Kapitel des Handbuchs
 * @param {object} paths Build-Pfade des Handbuchs
 * @param {string} paths.configFile Pfad zur Zensical-Konfiguration
 */
function writePdfConfig(manual, chapters, paths) {
    ensureDirectory(paths.buildDir)

    const version = getPackageVersion()
    const buildDate = getBuildDate()
    const pdfCopyright = `Pfarrplaner v.${version}, Stand: ${buildDate}`
    const nav = chapters
        .map((chapter) => `  - ${yamlString(chapter.title)}: ${chapter.file}`)
        .join('\n')
    const docsDir = relativeToConfig(paths.configFile, paths.docsDir)
    const siteDir = relativeToConfig(paths.configFile, paths.siteDir)
    const stylesheet = relativeToConfig(paths.configFile, path.join(PDF_TEMPLATE_DIR, 'pdf.css'))
    const cover = relativeToConfig(paths.configFile, path.join(PDF_TEMPLATE_DIR, 'cover.html.j2'))

    const config = [
        `site_name: ${yamlString(manual.title)}`,
        `site_url: ${yamlString(`https://handbuch.pfarrplaner.de/${manual.id}/`)}`,
        `site_description: ${yamlString(manual.description)}`,
        'site_author: Christoph Fischer',
        'copyright: Copyright (c) Christoph Fischer. Pfarrplaner steht unter der GNU General Public License Version 3 oder später.',
        `docs_dir: ${yamlString(docsDir)}`,
        `site_dir: ${yamlString(siteDir)}`,
        'use_directory_urls: true',
        'theme:',
        '  name: material',
        '  language: de',
        '  font: false',
        '  variant: classic',
        'plugins:',
        '  - search',
        '  - exporter:',
        '      formats:',
        '        pdf:',
        '          explicit: true',
        '          stylesheets:',
        `            - ${yamlString(stylesheet)}`,
        '          covers:',
        `            front: ${yamlString(cover)}`,
        '          footer:',
        "            right: 'Seite {page} von {pages}'",
        '          books:',
        `            - output: ${yamlString(manual.pdfFile)}`,
        '              metadata:',
        `                title: ${yamlString(manual.title)}`,
        '                author: Christoph Fischer',
        `                subject: ${yamlString(manual.description)}`,
        '              covers: limits',
        '              toc:',
        '                enabled: true',
        '                title: Inhaltsverzeichnis',
        '                depth: 1',
        'markdown_extensions:',
        '  - admonition',
        '  - attr_list',
        '  - md_in_html',
        '  - sane_lists',
        '  - tables',
        '  - toc:',
        '      permalink: true',
        '  - pymdownx.emoji:',
        '      emoji_index: !!python/name:zensical.extensions.emoji.twemoji',
        '      emoji_generator: !!python/name:zensical.extensions.emoji.to_svg',
        'extra:',
        `  pdf_version: ${yamlString(version)}`,
        `  pdf_date: ${yamlString(buildDate)}`,
        `  pdf_copyright: ${yamlString(pdfCopyright)}`,
        `  pdf_cover_title: ${yamlString(manual.coverTitle.replace('\\n', '<br>'))}`,
        `  pdf_cover_subtitle: ${yamlString(manual.coverSubtitle)}`,
        'nav:',
        nav,
        '',
    ].join('\n')

    fs.writeFileSync(paths.configFile, config)
}

/**
 * Führt einen externen Befehl aus und wartet auf seinen Abschluss.
 */
async function run(command, args, options = {}) {
    return new Promise((resolve, reject) => {
        const child = spawn(command, args, {
            cwd: options.cwd || BUILD_DIR,
            stdio: 'inherit',
            shell: process.platform === 'win32',
            ...options,
        })

        child.on('error', reject)
        child.on('exit', (code, signal) => {
            if (code === 0) {
                resolve()
                return
            }

            reject(new Error(`${command} ${args.join(' ')} failed with ${signal || code}`))
        })
    })
}

/**
 * Baut die vereinheitlichte Handbuch-Site mit Zensical.
 *
 * @returns {Promise<object>} Kapitel aller Handbücher, nach Handbuch-ID gruppiert
 */
async function buildUnifiedSite() {
    const manualChapters = Object.fromEntries(
        MANUALS.map((manual) => [manual.id, getManualChapters(manual.sourceDir)]),
    )

    prepareUnifiedSource()
    writeUnifiedConfig(manualChapters)

    removeDirectory(SITE_DIR)
    ensureDirectory(SITE_DIR)

    console.log(`Building unified handbook site into ${SITE_DIR}...`)
    console.log(`Using Zensical: ${ZENSICAL_BIN}`)
    await run(ZENSICAL_BIN, ['build', '-f', CONFIG_FILE], {
        cwd: BUILD_DIR,
    })

    return manualChapters
}

/**
 * Baut die Zensical-Site eines Handbuchs und druckt daraus das PDF-Book.
 *
 * @param {object} manual Handbuchdefinition
 * @param {object[]} chapters Kapitel des Handbuchs
 * @returns {Promise<void>} Abschluss des PDF-Builds
 */
async function buildPdf(manual, chapters) {
    const paths = pdfBuildPaths(manual)
    removeDirectory(paths.buildDir)
    ensureDirectory(paths.buildDir)
    preparePdfSource(manual, paths)
    writePdfTemplates()
    writePdfConfig(manual, chapters, paths)

    console.log(`Building Zensical site for ${manual.title}...`)
    await run(ZENSICAL_BIN, ['build', '-f', paths.configFile], {
        cwd: paths.buildDir,
    })

    console.log(`Printing PDF for ${manual.title}...`)
    await run(MKDOCS_EXPORTER_BIN, ['build', '-f', paths.configFile], {
        cwd: paths.buildDir,
    })

    const targetDir = path.join(SITE_DIR, manual.id)
    ensureDirectory(targetDir)
    fs.copyFileSync(path.join(paths.siteDir, manual.pdfFile), path.join(targetDir, manual.pdfFile))
}

;(async () => {
    const manualChapters = await buildUnifiedSite()

    for (const manual of MANUALS) {
        await buildPdf(manual, manualChapters[manual.id])
    }
})().catch((error) => {
    if (error.code === 'ENOENT' || error.message.includes('ENOENT')) {
        console.error(
            'Zensical or mkdocs-exporter was not found. Install the manual build dependencies with:',
        )
        console.error('  python3 -m pip install -r requirements-manual.txt')
        console.error('  playwright install --with-deps --only-shell chromium')
    }

    console.error(error.message)
    process.exit(1)
})
