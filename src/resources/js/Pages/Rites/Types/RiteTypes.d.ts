/**
 * Typen für die Riten-Assistenten und -Editoren.
 */

/** Mitglied eines Pools. */
export interface PoolUser {
    /** Benutzer-ID. */
    id: number
    /** Anzeigename. */
    name: string
    /** Telefonnummer. */
    phone?: string
    /** E-Mail-Adresse. */
    email?: string
    /** Weitere Felder des Benutzers. */
    [key: string]: unknown
}

/** Abwesenheit einer Person. */
export interface PoolAbsence {
    /** Beginn der Abwesenheit. */
    from: string
    /** Ende der Abwesenheit. */
    to: string
    /** Grund der Abwesenheit. */
    reason: string
}

/** Gottesdienst einer Person im Pool. */
export interface PoolService {
    /** Datum des Gottesdienstes. */
    date: string
    /** Angezeigter Ort. */
    locationText: string
    /** Titel des Gottesdienstes. */
    titleText: string
}

/** Gemasterter Pool mit seinem Zeitraum. */
export interface MasteredPool {
    /** Pool mit seinen Mitgliedern. */
    pool: {
        /** Name des Pools. */
        name: string
        /** Mitglieder des Pools. */
        users: PoolUser[]
    }
    /** Beginn des Mastering-Zeitraums. */
    start: string
    /** Ende des Mastering-Zeitraums. */
    end: string
}

/** Anhang eines Riten-Eintrags. */
export type RiteAttachment =
    import('../../../components/Ui/elements/attachmentTypes').AttachmentRecord

/** Formulardaten einer Taufe. */
export interface BaptismFormData {
    /** Tauf-ID. */
    id: number
    /** Serverzeitpunkt der letzten Änderung. */
    updated_at?: string | null
    /** Anhänge. */
    attachments: RiteAttachment[]
    /** Geburtsdatum. */
    dob: string | null
    /** Datum des Erstkontakts. */
    first_contact_on: string | null
    /** Termin der Taufe. */
    appointment: string | null
    /** Datum der angeforderten Entlassung. */
    dimissorial_requested: string | null
    /** Datum der erhaltenen Entlassung. */
    dimissorial_received: string | null
    /** Name der kontaktierten Person. */
    first_contact_with: string | null
    /** Geburtsort. */
    birth_place: string | null
    /** Adresse der zu taufenden Person. */
    candidate_address: string | null
    /** Ort der zu taufenden Person. */
    candidate_city: string | null
    /** E-Mail-Adresse der zu taufenden Person. */
    candidate_email: string | null
    /** Telefonnummer der zu taufenden Person. */
    candidate_phone: string | null
    /** Postleitzahl der zu taufenden Person. */
    candidate_zip: string | null
    /** Name der zu taufenden Person. */
    candidate_name: string | null
    /** Gemeinde-ID. */
    city_id: number | null
    /** Gibt an, ob eine Entlassung benötigt wird. */
    needs_dimissorial: boolean
    /** Notizen. */
    notes: string | null
    /** Gibt an, ob die Taufe bearbeitet wurde. */
    processed: boolean
    /** Eingesetztes Fürwort-Set. */
    pronoun_set: number | null
    /** Gibt an, ob die Anmeldung registriert ist. */
    registered: boolean
    /** Gottesdienst-ID. */
    service_id: number | null
    /** Gibt an, ob die Anmeldung unterschrieben ist. */
    signed: boolean
    /** Gibt an, ob die Urkunden erstellt sind. */
    docs_ready: boolean
    /** Ort, an dem die Urkunden hinterlegt sind. */
    docs_where: string | null
    /** Text des Taufscheins. */
    text: string | null
}

/** Gottesdienst im Trauungsformular. */
export interface WeddingService {
    /** Gottesdienst-ID. */
    id: number
    /** Datum. */
    date: string
    /** Uhrzeit. */
    timeText: string
    /** Ort. */
    locationText: string
    /** Mitwirkende Pfarrer:innen. */
    pastors: Array<{ id: number; name: string }>
}

/** Formulardaten einer Trauung. */
export interface WeddingFormData {
    /** Trauungs-ID. */
    id: number
    /** Serverzeitpunkt der letzten Änderung. */
    updated_at?: string | null
    /** Anhänge. */
    attachments: RiteAttachment[]
    /** Datum der Trauung. */
    appointment: string | null
    /** Formularformat. */
    docs_format: number
    /** Gibt an, ob eine Genehmigung nötig ist. */
    needs_permission: number
    /** Gemeinde-ID. */
    city_id: number | null
    /** Gottesdienst. */
    service: WeddingService
    /** Erste:r Ehepartner:in. */
    spouse1_name: string | null
    /** Zweite:r Ehepartner:in. */
    spouse2_name: string | null
    /** Geburtsnamen der Ehepartner:innen. */
    spouse1_birth_name: string | null
    spouse2_birth_name: string | null
    /** Telefonnummern der Ehepartner:innen. */
    spouse1_phone: string | null
    spouse2_phone: string | null
    /** E-Mail-Adressen der Ehepartner:innen. */
    spouse1_email: string | null
    spouse2_email: string | null
    /** Geburtsdaten der Ehepartner:innen. */
    spouse1_dob: string | null
    spouse2_dob: string | null
    /** Gibt an, ob Entlassscheine benötigt werden. */
    spouse1_needs_dimissorial: boolean
    spouse2_needs_dimissorial: boolean
    /** Aussteller der Entlassscheine. */
    spouse1_dimissorial_issuer: string | null
    spouse2_dimissorial_issuer: string | null
    /** Daten der angeforderten Entlassscheine. */
    spouse1_dimissorial_requested: string | null
    spouse2_dimissorial_requested: string | null
    /** Daten der erhaltenen Entlassscheine. */
    spouse1_dimissorial_received: string | null
    spouse2_dimissorial_received: string | null
    /** Datum der angeforderten Genehmigung. */
    permission_requested: string | null
    /** Datum der erhaltenen Genehmigung. */
    permission_received: string | null
    /** Blumenschmuck. */
    flowers: string | null
    /** Geschenk. */
    gift: string | null
    /** Musik. */
    music: string | null
    /** Notizen. */
    notes: string | null
    /** Gibt an, ob die Trauung bearbeitet wurde. */
    processed: boolean
    /** Gibt an, ob die Anmeldung registriert ist. */
    registered: boolean
    /** Gibt an, ob die Anmeldung unterschrieben ist. */
    signed: boolean
    /** Gibt an, ob die Urkunden erstellt sind. */
    docs_ready: boolean
    /** Ort, an dem die Urkunden hinterlegt sind. */
    docs_where: string | null
    /** Text des Trauscheins. */
    text: string | null
}

/** Gottesdienst im Beerdigungsformular. */
export interface FuneralService {
    /** Gottesdienst-ID. */
    id: number
    /** Datum. */
    date: string
    /** Uhrzeit. */
    timeText: string
    /** Ort. */
    locationText: string
    /** Mitwirkende Pfarrer:innen. */
    pastors: Array<{ id: number; name: string }>
    /** Predigttext. */
    sermon?: { reference?: string }
}

/** Beerdigungseintrag aus den Seiten-Props. */
export interface FuneralRecord {
    /** Beerdigungs-ID. */
    id: number
    /** Serverzeitpunkt der letzten Änderung. */
    updated_at?: string | null
    /** Name der verstorbenen Person. */
    buried_name: string
    /** Zugehöriger Gottesdienst. */
    service: {
        /** Slug des Gottesdienstes. */
        slug: string
        /** Predigttext. */
        sermon?: { reference?: string }
    }
}

/** Fürwort-Set im Beerdigungsformular. */
export interface PronounSet {
    /** Schlüssel des Sets. */
    key: string
    /** Anzeigebezeichnung. */
    label: string
}

/** Formulardaten einer Beerdigung. */
export interface FuneralFormData {
    /** Beerdigungs-ID. */
    id: number
    /** Serverzeitpunkt der letzten Änderung. */
    updated_at?: string | null
    /** Anhänge. */
    attachments: RiteAttachment[]
    /** Lebenslauf. */
    life: string
    /** Termin der Beerdigung. */
    appointment: string | null
    /** Geburtsdatum. */
    dob: string | null
    /** Sterbedatum. */
    dod: string | null
    /** Datum des Aufgebots. */
    announcement: string | null
    /** Datum der Totenwache. */
    wake: string | null
    /** Ort der Totenwache. */
    wake_location: string | null
    /** Datum der angeforderten Entlassung. */
    dimissorial_requested: string | null
    /** Datum der erhaltenen Entlassung. */
    dimissorial_received: string | null
    /** Taufdatum. */
    baptism_date: string | null
    /** Konfirmationsdatum. */
    confirmation_date: string | null
    /** Traudatum. */
    wedding_date: string | null
    /** Sterbedatum der Ehepartner:in. */
    dod_spouse: string | null
    /** Geburtsort. */
    birth_place: string | null
    /** Sterbeort. */
    death_place: string | null
    /** Geburtsname. */
    birth_name: string | null
    /** Rufname. */
    spoken_name: string | null
    /** Art der Bestattung. */
    type: string | null
    /** Charakterbeschreibung. */
    character: string | null
    /** Kirchliches Leben. */
    faith: string | null
    /** Kindheit. */
    childhood: string | null
    /** Beruf. */
    profession: string | null
    /** Berufsleben. */
    professional_life: string | null
    /** Familie. */
    family: string | null
    /** Kinder. */
    children: string | null
    /** Weitere Angehörige. */
    further_family: string | null
    /** Weiteres Leben. */
    further_life: string | null
    /** Zitate. */
    quotes: string | null
    /** Eulogien. */
    eulogies: string | null
    /** Ereignisse. */
    events: string | null
    /** Eltern und Herkunftsfamilie. */
    parents: string | null
    /** Notizen. */
    notes: string | null
    /** Text des Trauerblattes. */
    text: string | null
    /** Konfirmationstext. */
    confirmation_text: string | null
    /** Trauspruch. */
    wedding_text: string | null
    /** Gottesdienst. */
    service: FuneralService
    /** Eingesetztes Fürwort-Set. */
    pronoun_set: number | null
    /** Gibt an, ob eine Entlassung benötigt wird. */
    needs_dimissorial: boolean
    /** Gibt an, ob die Beerdigung bearbeitet wurde. */
    processed: boolean
    /** Angehörige:r. */
    relative_name: string | null
    /** Adresse der Angehörigen. */
    relative_address: string | null
    /** Postleitzahl der Angehörigen. */
    relative_zip: string | null
    /** Ort der Angehörigen. */
    relative_city: string | null
    /** Kontaktdaten der Angehörigen. */
    relative_contact_data: string | null
    /** Verstorbene:r. */
    buried_name: string | null
    /** Adresse der verstorbenen Person. */
    buried_address: string | null
    /** Postleitzahl der verstorbenen Person. */
    buried_zip: string | null
    /** Ort der verstorbenen Person. */
    buried_city: string | null
    /** Anschrift für den Termin. */
    appointment_address: string | null
    /** Bestattungsinstitut. */
    undertaker: string | null
    /** Ehepartner:in. */
    spouse: string | null
    /** Anzahl der Mitwirkenden. */
    attending: string | null
    /** Taufe. */
    baptism: string | null
    /** Konfirmation. */
    confirmation: string | null
    /** Tod. */
    death: string | null
}

/** Lokal zwischengespeicherter Entwurf eines Riten-Eintrags. */
export interface RiteDraft<T = Record<string, unknown>> {
    /** Formulardaten des Entwurfs. */
    data: T
    /** Zeitpunkt der Speicherung. */
    updatedAt: string
}

/** Abwesenheits- und Dienstinformationen eines Poolmitglieds. */
export interface PoolUserInfo {
    /** Gibt an, ob die Person abwesend ist. */
    absent: boolean
    /** Gottesdienste der Person. */
    services: PoolService[]
    /** Abwesenheiten der Person. */
    absences: PoolAbsence[]
}
