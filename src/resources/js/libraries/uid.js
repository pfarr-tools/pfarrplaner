let n = 0
/**
 * Erzeugt eine fortlaufend eindeutige ID mit dem Präfix pf-.
 */
export const uid = () => `pf-${++n}`
