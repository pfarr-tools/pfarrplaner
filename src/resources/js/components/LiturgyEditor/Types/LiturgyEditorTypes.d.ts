/**
 * Gemeinsame Typen für den LiturgyEditor.
 *
 * Die Daten stammen aus den Laravel-Modellen und werden als JSON an die
 * Vue-Komponenten übergeben.
 */

/** Person, die an einem Gottesdienst mitwirkt. */
export interface Person {
    id: number
    name: string
    spoken_name?: string
    [key: string]: unknown
}

/** Ereignis mit bezogenem Text (Taufe, Beerdigung oder Trauung). */
export interface RiteEvent {
    id?: number
    text?: string
    confirmation_text?: string
    wedding_text?: string
    candidate_name?: string
    buried_name?: string
    spouse1_name?: string
    spouse2_name?: string
    dob?: string
    dod?: string
    spoken_name?: string
    birth_name?: string
    birth_place?: string
    death_place?: string
    age?: number | string
    pronoun_set?: string
    pronoun_set1?: string
    pronoun_set2?: string
    type?: string
    [key: string]: unknown
}

/** Editierbare Zuordnung eines Liedes zu einem Gesangbuch. */
export interface EditableSongbook {
    id: number | null
    name: string
    code: string
    description?: string
    image?: string | null
    isbn?: string | null
    color?: string
    pivot: {
        id?: number
        reference: string
        song_id: number | null
        songbook_id: number | null
        color: string
    }
    [key: string]: unknown
}

/** Liturgische Informationen eines Gottesdienstes. */
export interface LiturgicalInfo {
    title: string
    currentPerikope?: string
    litTextsPerikope1?: string
    litTextsPerikope2?: string
    litTextsPerikope3?: string
    litTextsPerikope4?: string
    litTextsPerikope5?: string
    litTextsPerikope6?: string
    litTextsWeeklyPsalm?: string
    litTextsWeeklyQuote?: string
    [key: string]: string | undefined
}

/** Strophe eines Liedes. */
export interface SongVerse {
    id?: number
    number: string | number
    text?: string
    refrain_before?: boolean
    refrain_after?: boolean
    [key: string]: unknown
}

/** Detailangaben zu einem Lied. */
export interface Song {
    id: number
    title?: string
    copyrights?: string
    refrain?: string
    verses: SongVerse[]
    notation?: string
    altEG?: string
    melody?: string
    [key: string]: unknown
}

/** Referenz auf ein Lied in einem Gesangbuch. */
export interface SongReference {
    id: number
    title?: string
    song?: Song
    code?: string
    reference?: string | number
    songbook?: Songbook
    songbook_abbreviation?: string
    [key: string]: unknown
}

/** Angaben zu einem Gesangbuch. */
export interface Songbook {
    id: number
    name: string
    code: string
    abbreviation?: string
    color?: string
    description?: string
    isbn?: string
    pivot?: { songbook_id?: number; song_id?: number; number?: string | number }
    [key: string]: unknown
}

/** Ein Eintrag im Ersetzungsmenü für liturgische Texte. */
export interface ReplacementMenu {
    title?: string
    icon: string
    show: boolean
    items: Record<string, string | number | undefined>
}

/** Gemeinsamer Basistyp für Abschnitte und Ablaufelemente. */
export interface LiturgyElement {
    id: number
    title?: string
    data_type?: string
    data?: LiturgyItemData
    [key: string]: unknown
}

/** Ein Psalm, wie er aus der Psalm-Bibliothek geladen wird. */
export interface Psalm {
    id: number | string
    title?: string
    intro?: string
    text?: string
    copyrights?: string
    songbook?: string
    songbook_abbreviation?: string
    reference?: string | number
    name?: string
    [key: string]: unknown
}

/** Ablaufelement mit einem zugeordneten Psalm. */
export interface PsalmItem extends LiturgyItem {
    data: LiturgyItemData & { psalm: Psalm }
}

/** Datenfeld eines Ablaufelements. */
export interface LiturgyItemData {
    agenda_instructions?: string
    description?: string
    handoutText?: string
    handoutSuppressTitle?: boolean
    slideText?: string
    intro?: string
    customText?: string
    customSource?: string
    fullText?: string
    showInHandouts?: boolean
    time?: string
    wpm?: number | string
    responsible: Person[]
    needs_replacement?: string
    psalm?: Psalm
    song?: SongReference
    text?: string
    title?: string
    reference?: string
    source?: string
    start?: string
    verse?: string
    verses?: string
    [key: string]: unknown
}

/** Ein Element im Ablaufplan. */
export interface LiturgyItem {
    id: number
    title?: string
    subtitle?: string
    data_type: string
    typeDescription?: string
    data: LiturgyItemData
    editing?: boolean
    focused?: boolean
    liturgy_block_id?: number
    sortable?: number
    [key: string]: unknown
}

/** Ablaufelement mit einem zugeordneten Lied. */
export interface SongItem extends LiturgyItem {
    data: LiturgyItemData & { song: SongReference; verses: string }
}

/** Ein Abschnitt im Ablaufplan. */
export interface LiturgyBlock {
    id: number
    title?: string
    data_type?: string
    typeDescription?: string
    items: LiturgyItem[]
    editing?: boolean
    focused?: boolean
    sortable?: number
    [key: string]: unknown
}

/** Liturgischer Text aus der Textbibliothek. */
export interface LiturgicalText {
    id: number
    title?: string
    text?: string
    source?: string
    [key: string]: unknown
}

/** Vom übergeordneten Editor bereitgestellte Auswahllisten. */
export interface InjectedLists {
    songs: SongReference[]
    texts: LiturgicalText[]
    sermons: Sermon[]
    ministries: Person[]
}

/** Liturgische Angaben für die Anzeige im InfoPane. */
export interface LiturgyInfoPanel {
    Bezeichnung?: string
    Festkreis?: string
    'CSS-Farbe'?: string
    Lesejahr?: string | number
    title?: string
    Wochenspruch?: string | { Bibelstelle?: string; URL?: string | null }
    Psalm?: string | { Bibelstelle?: string; URL?: string | null }
    Predigt?: string | { Bibelstelle?: string; URL?: string | null }
    Perikopen?: Record<string, string | { Bibelstelle?: string; URL?: string | null } | undefined>
    Lieder?: Array<{ Buch?: string; Nummer?: string; Titel?: string }>
    Links?: Record<string, string>
    DKJ?: { URL?: string }
    [key: string]: unknown
}

/** Predigt eines Gottesdienstes. */
export interface Sermon {
    id: number
    title?: string
    subtitle?: string
    reference?: string
    text?: string
    [key: string]: unknown
}

/** Gottesdienst mit den für den LiturgyEditor relevanten Relationen. */
export interface Service {
    id: number
    slug: string
    date?: string
    timeText?: string
    locationText?: string
    city_id?: number
    city?: unknown
    sermon: Sermon | null
    sermon_id?: number
    liturgicalInfo?: LiturgicalInfo
    liturgy_blocks: LiturgyBlock[]
    baptisms: RiteEvent[]
    funerals: RiteEvent[]
    weddings: RiteEvent[]
    participants: Person[]
    pastors: Person[]
    organists: Person[]
    sacristans: Person[]
    ministriesByCategory?: Record<string, Person[]>
    isEditable?: boolean
    isAlternateProprium?: boolean
    alt_proprium?: string | number
    attachments?: unknown[]
    [key: string]: unknown
}

/** Konfiguration eines herunterladbaren Liturgieblatts. */
export interface LiturgySheet {
    key: string
    title?: string
    privileged?: boolean
    configurationComponent?: unknown
    configurationCloseOnly?: boolean
    config?: Record<string, unknown>
    [key: string]: unknown
}

/** Option der Auswahl verantwortlicher Personen. */
export interface ResponsibleOption {
    id?: string | number
    name?: string
    category?: string
    type?: string
    [key: string]: unknown
}

/** Ablaufelement mit bearbeitbaren Verantwortlichen. */
export interface PeopleEditorItem {
    id: number
    data_type?: string
    data: {
        responsible: Array<ResponsibleOption | string>
        agenda_description?: string
        [key: string]: unknown
    }
    [key: string]: unknown
}

/** Anhang, der in ein Liturgieblatt eingebunden werden kann. */
export interface Attachment {
    id: number
    cut?: string
    [key: string]: unknown
}

/** Von Inertia geteilte-Seiten-Props. */
export interface LiturgyPageProps {
    currentUser: { data: { id: number; api_token: string; [key: string]: unknown } }
    settings: {
        liturgy_times_rounded?: boolean
        wpm?: number
        [key: string]: unknown
    }
    labels: {
        pastor: string
        organist: string
        sacristan: string
        [key: string]: string
    }
    [key: string]: unknown
}
