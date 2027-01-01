import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { generateOpenApiTypes } from '../../../scripts/generate-openapi-types.mjs'

describe('OpenAPI TypeScript-Verträge', () => {
    it('sind mit public/openapi.json synchron', async () => {
        const specPath = path.resolve('public/openapi.json')
        const outputPath = path.resolve('resources/js/types/openapi.generated.d.ts')
        const spec = JSON.parse(fs.readFileSync(specPath, 'utf8'))
        const expected = await generateOpenApiTypes(spec)
        const actual = fs.readFileSync(outputPath, 'utf8')

        expect(actual).toBe(expected)
    })

    it('enthalten Schemata und typisierte Operationen', async () => {
        const spec = JSON.parse(fs.readFileSync(path.resolve('public/openapi.json'), 'utf8'))
        const output = await generateOpenApiTypes(spec)

        expect(output).toContain('export interface CalendarEntryPresentation')
        expect(output).toContain('export interface RecurrencePreviewInput')
        expect(output).toContain('calendarEntries:')
        expect(output).toContain('recurrencePreview:')
        expect(output).toContain('export type ApiOperation = keyof ApiOperations')
    })
})
