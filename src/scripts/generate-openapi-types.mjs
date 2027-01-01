import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import * as prettier from 'prettier'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const ROOT = path.resolve(__dirname, '..')
const INPUT = path.join(ROOT, 'public', 'openapi.json')
const OUTPUT = path.join(ROOT, 'resources', 'js', 'types', 'openapi.generated.d.ts')

/**
 * Escapes text for use inside a JSDoc comment.
 *
 * @param {string} value Raw documentation text.
 * @returns {string} Escaped text.
 */
function escapeDoc(value) {
    return value.replaceAll('*/', '*\\/').trim()
}

/**
 * Erzeugt die Dokumentation eines Schemas inklusive Datums- und Zeitzonenkonvention.
 *
 * @param {{ description?: string, format?: string } | undefined} schema OpenAPI-Schema.
 * @returns {string} Dokumentationstext.
 */
function formatDoc(schema) {
    if (!schema || typeof schema !== 'object') return ''
    if (schema.format === 'date-time') {
        return schema.description
            ? `${schema.description} ISO-8601-Zeitpunkt in UTC.`
            : 'ISO-8601-Zeitpunkt in UTC.'
    }
    if (schema.format === 'date') {
        return schema.description
            ? `${schema.description} Kalendertag im Format YYYY-MM-DD (Europe/Berlin).`
            : 'Kalendertag im Format YYYY-MM-DD (Europe/Berlin).'
    }
    return schema.description ?? ''
}

/**
 * Formats a JSDoc block with a consistent indentation.
 *
 * @param {string | undefined} description Documentation text.
 * @param {string} indent Leading whitespace.
 * @returns {string} Formatted JSDoc block or an empty string.
 */
function doc(description, indent = '') {
    if (!description || description.trim() === '') return ''
    const lines = escapeDoc(description).split(/\r?\n/)
    if (lines.length === 1) return `${indent}/** ${lines[0]} */\n`
    return `${indent}/**\n${lines.map((line) => `${indent} *${line ? ` ${line}` : ''}`).join('\n')}\n${indent} */\n`
}

/**
 * Returns a TypeScript-safe object property key.
 *
 * @param {string} name Raw property name.
 * @returns {string} Quoted or bare key.
 */
function propertyKey(name) {
    return /^[A-Za-z_$][A-Za-z0-9_$]*$/.test(name) ? name : JSON.stringify(name)
}

/**
 * Converts an OpenAPI schema into a TypeScript type expression.
 *
 * @param {Record<string, any>} schema OpenAPI schema object.
 * @param {string} indent Current indentation.
 * @returns {string} TypeScript expression.
 */
function schemaType(schema, indent = '') {
    if (!schema || typeof schema !== 'object') return 'unknown'
    if (schema.$ref) {
        const name = String(schema.$ref).split('/').at(-1)
        return schema.nullable ? `${name} | null` : name
    }
    if (Array.isArray(schema.enum)) {
        const values = schema.enum.map((value) => JSON.stringify(value)).join(' | ')
        return schema.nullable ? `${values} | null` : values
    }
    if (schema.oneOf || schema.anyOf) {
        const options = /** @type {Array<Record<string, any>>} */ (
            schema.oneOf ?? schema.anyOf
        ).map((item) => schemaType(item, indent))
        const union = [...new Set(options)].join(' | ')
        return schema.nullable ? `${union} | null` : union
    }
    if (Array.isArray(schema.allOf)) {
        const merged = schema.allOf
            .map((item) => schemaType(item, indent))
            .filter((item) => item !== 'unknown')
        return merged.length > 0 ? merged.join(' & ') : 'unknown'
    }
    if (Array.isArray(schema.type)) {
        const union = schema.type.map((type) => schemaType({ ...schema, type }, indent)).join(' | ')
        return union
    }
    let type = 'unknown'
    switch (schema.type) {
        case 'string':
            type = 'string'
            break
        case 'integer':
        case 'number':
            type = 'number'
            break
        case 'boolean':
            type = 'boolean'
            break
        case 'array':
            type = `Array<${schemaType(schema.items ?? {}, indent)}>`
            break
        case 'object':
        case undefined: {
            const properties = schema.properties ?? {}
            const keys = Object.keys(properties)
            if (keys.length === 0) {
                type =
                    schema.additionalProperties && typeof schema.additionalProperties === 'object'
                        ? `Record<string, ${schemaType(schema.additionalProperties, indent)}>`
                        : 'Record<string, unknown>'
                break
            }
            const required = new Set(schema.required ?? [])
            const innerIndent = `${indent}    `
            const lines = keys.map((key) => {
                const property = properties[key]
                const optional = required.has(key) ? '' : '?'
                return `${doc(formatDoc(property), innerIndent)}${innerIndent}${propertyKey(key)}${optional}: ${schemaType(property, innerIndent)}`
            })
            if (schema.additionalProperties) {
                lines.push(`${innerIndent}[key: string]: unknown`)
            }
            type = `{\n${lines.join('\n')}\n${indent}}`
            break
        }
        default:
            type = 'unknown'
    }
    return schema.nullable ? `${type} | null` : type
}

/**
 * Converts an OpenAPI schema into an exported TypeScript declaration.
 *
 * @param {string} name Schema name.
 * @param {Record<string, any>} schema OpenAPI schema.
 * @returns {string} TypeScript declaration.
 */
function schemaDeclaration(name, schema) {
    if (
        schema.type === 'object' &&
        schema.properties &&
        Object.keys(schema.properties).length > 0
    ) {
        const type = schemaType(schema, '')
        return `${doc(schema.description)}export interface ${name} ${type}\n`
    }
    return `${doc(schema.description)}export type ${name} = ${schemaType(schema, '')}\n`
}

/**
 * Converts a schema or inline object into a named query interface.
 *
 * @param {string} name Interface name.
 * @param {Array<Record<string, any>>} parameters OpenAPI query parameters.
 * @param {string | undefined} description Operation description.
 * @returns {string} Interface declaration.
 */
function queryDeclaration(name, parameters, description) {
    const lines = parameters.map((parameter) => {
        const optional = parameter.required ? '' : '?'
        const parameterDoc = doc(formatDoc(parameter), '    ')
        return `${parameterDoc}    ${propertyKey(parameter.name)}${optional}: ${schemaType(parameter.schema ?? {}, '    ')}`
    })
    return `${doc(description)}export interface ${name} {\n${lines.join('\n')}\n}\n`
}

/**
 * Returns the JSON schema of an OpenAPI content container.
 *
 * @param {Record<string, any> | undefined} content Content map.
 * @returns {Record<string, any> | undefined} JSON schema.
 */
function jsonSchema(content) {
    return content?.['application/json']?.schema
}

/**
 * Builds the complete generated TypeScript module from an OpenAPI document.
 *
 * @param {Record<string, any>} spec OpenAPI document.
 * @returns {Promise<string>} Formatted TypeScript source.
 */
export async function generateOpenApiTypes(spec) {
    const blocks = [
        `// Diese Datei wurde von scripts/generate-openapi-types.mjs aus public/openapi.json erzeugt.\n// Nicht manuell bearbeiten; stattdessen OpenAPI-Attribute und public/openapi.json aktualisieren.\n`,
    ]
    const schemas = spec.components?.schemas ?? {}
    for (const name of Object.keys(schemas).sort()) {
        blocks.push(schemaDeclaration(name, schemas[name]))
    }

    const queryBlocks = []
    const operationEntries = []
    const paths = spec.paths ?? {}
    for (const pathKey of Object.keys(paths).sort()) {
        const pathItem = paths[pathKey]
        for (const method of ['get', 'post', 'put', 'patch', 'delete']) {
            const operation = pathItem?.[method]
            if (!operation) continue
            const operationId = operation.operationId
            if (typeof operationId !== 'string' || operationId === '') {
                throw new Error(
                    `OpenAPI operation ${method.toUpperCase()} ${pathKey} has no operationId`,
                )
            }
            /** Query-Parameter der aktuellen Operation. */
            const queryParams = (operation.parameters ?? []).filter(
                (parameter) => parameter.in === 'query',
            )
            const queryTypeName = `${operationId.charAt(0).toUpperCase()}${operationId.slice(1)}Query`
            let queryType = 'never'
            if (queryParams.length > 0) {
                queryBlocks.push(
                    queryDeclaration(queryTypeName, queryParams, operation.description),
                )
                queryType = queryTypeName
            }
            const bodySchema = jsonSchema(operation.requestBody?.content)
            const bodyType = bodySchema ? schemaType(bodySchema, '        ') : 'never'
            const responses = operation.responses ?? {}
            const successResponse = responses['200'] ?? responses['201'] ?? responses['204'] ?? {}
            let responseType = 'unknown'
            if (successResponse && typeof successResponse === 'object') {
                const responseSchema = jsonSchema(successResponse.content)
                responseType = responseSchema ? schemaType(responseSchema, '        ') : 'void'
            }
            operationEntries.push(`    ${propertyKey(operationId)}: {
        method: '${method.toUpperCase()}'
        path: ${JSON.stringify(pathKey)}
        query: ${queryType}
        body: ${bodyType}
        response: ${responseType}
    }`)
        }
    }
    blocks.push(...queryBlocks)
    blocks.push(
        `${doc('Typisierte Zuordnung aller dokumentierten API-Operationen.')}export interface ApiOperations {\n${operationEntries.join('\n')}\n}\n`,
    )
    blocks.push(
        `/** Kennung einer dokumentierten API-Operation. */\nexport type ApiOperation = keyof ApiOperations\n`,
    )

    const raw = blocks.join('\n')
    /** Wirksame Prettier-Konfiguration für die generierte Datei. */
    const config = (await prettier.resolveConfig(OUTPUT)) ?? {}
    return prettier.format(raw, {
        ...config,
        tabWidth: config.tabWidth ?? 4,
        parser: 'typescript',
        filepath: OUTPUT,
    })
}

/**
 * Reads public/openapi.json and writes or checks the generated declaration.
 *
 * @returns {Promise<number>} Process exit code.
 */
async function main() {
    const check = process.argv.includes('--check')
    const spec = JSON.parse(fs.readFileSync(INPUT, 'utf8'))
    const output = await generateOpenApiTypes(spec)
    if (check) {
        const current = fs.existsSync(OUTPUT) ? fs.readFileSync(OUTPUT, 'utf8') : ''
        if (current !== output) {
            console.error(
                `${path.relative(ROOT, OUTPUT)} ist nicht aktuell. Bitte "npm run api:types" ausführen.`,
            )
            return 1
        }
        console.log(`${path.relative(ROOT, OUTPUT)} ist aktuell.`)
        return 0
    }
    fs.writeFileSync(OUTPUT, output)
    console.log(`OpenAPI-TypeScript-Typen geschrieben: ${path.relative(ROOT, OUTPUT)}`)
    return 0
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    process.exit(await main())
}
