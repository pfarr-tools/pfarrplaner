import { NameService } from '@/libraries/NameService.js'

describe('NameService — comma format ("Last, First")', () => {
    it('parses first name', () =>
        expect(new NameService('Fischer, Christoph').first).toBe('Christoph'))
    it('parses last name', () => expect(new NameService('Fischer, Christoph').last).toBe('Fischer'))
    it('builds full name', () =>
        expect(new NameService('Fischer, Christoph').name).toBe('Christoph Fischer'))
    it('builds split array [last, first]', () => {
        expect(new NameService('Fischer, Christoph').split).toEqual(['Fischer', 'Christoph'])
    })

    it('trims whitespace around both comma-separated names', () => {
        const paddedName = new NameService('  Fischer  ,  Christoph  ')

        expect(paddedName.first).toBe('Christoph')
        expect(paddedName.last).toBe('Fischer')
    })
})

describe('NameService — space format ("First Last")', () => {
    it('parses single first + single last', () => {
        const ns = new NameService('Hans Müller')
        expect(ns.first).toBe('Hans')
        expect(ns.last).toBe('Müller')
    })
    it('treats all but last word as first name', () => {
        const ns = new NameService('Hans Peter Müller')
        expect(ns.first).toBe('Hans Peter')
        expect(ns.last).toBe('Müller')
    })
})

describe('NameService — spokenName override', () => {
    it('overrides first name', () => {
        expect(new NameService('Fischer, Christoph', 'Chris').first).toBe('Chris')
    })
    it('uses overridden name in .name', () => {
        expect(new NameService('Fischer, Christoph', 'Chris').name).toBe('Chris Fischer')
    })
    it('keeps last name unchanged', () => {
        expect(new NameService('Fischer, Christoph', 'Chris').last).toBe('Fischer')
    })
})

describe('NameService — empty display name', () => {
    it.each([null, undefined, ''])('keeps %s as an empty name', (displayName) => {
        const name = new NameService(displayName)

        expect(name.first).toBe('')
        expect(name.last).toBe('')
        expect(name.name).toBe(' ')
        expect(name.split).toEqual(['', ''])
    })
})
