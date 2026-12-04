export default {
    packageManager: 'npm',
    testRunner: 'vitest',
    reporters: ['clear-text', 'dots'],
    coverageAnalysis: 'perTest',
    concurrency: 4,
    timeoutMS: 30000,
    warnings: { preprocessorErrors: false },
    mutate: [
        'resources/js/helpers/plannerDates.js',
        'resources/js/libraries/NameService.js',
        'resources/js/libraries/sanitizeHtml.ts',
    ],
    thresholds: { high: 80, low: 60, break: 50 },
    vitest: {
        configFile: 'vitest.config.mjs',
    },
}
