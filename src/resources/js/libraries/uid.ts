let n = 0
/**
 * Erzeugt eine fortlaufend eindeutige ID mit dem Präfix pf-.
 */
/** @returns {string} Eine eindeutige ID. */
export const uid = (): string => `pf-${++n}`
