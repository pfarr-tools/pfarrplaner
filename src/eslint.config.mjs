import eslint from '@eslint/js'
import prettier from 'eslint-config-prettier/flat'
import jsdoc from 'eslint-plugin-jsdoc'
import vue from 'eslint-plugin-vue'
import globalsPackage from 'globals'

const globals = {
    ...globalsPackage.browser,
    __dirname: 'readonly',
    console: 'readonly',
    define: 'readonly',
    describe: 'readonly',
    document: 'readonly',
    expect: 'readonly',
    it: 'readonly',
    Node: 'readonly',
    process: 'readonly',
    vi: 'readonly',
    window: 'readonly',
    route: 'readonly',
    moment: 'readonly',
}

export default [
    {
        ignores: [
            'build/**',
            'node_modules/**',
            'public/build/**',
            'public/js/app.js',
            'public/js/vue-app.js',
            'public/landing/assets/vendor/**',
            'storage/**',
            'tests/js/coverage/**',
            'vendor/**',
        ],
    },
    {
        files: ['public/js/pfarrplaner/**/*.js', 'resources/scripts/pfarrplaner/**/*.js'],
        languageOptions: {
            globals: {
                $: 'readonly',
                jQuery: 'readonly',
                axios: 'readonly',
                Vue: 'readonly',
                attachments: 'readonly',
                adjustment: 'readonly',
                commentOwner: 'readonly',
                commentOwnerClass: 'readonly',
                setDirty: 'readonly',
                setLimitedColumnStatus: 'readonly',
                checkForUpdates: 'readonly',
                commentRoute: 'readonly',
                slave: 'readonly',
            },
        },
    },
    {
        files: [
            'public/landing/assets/js/**/*.js',
            'resources/js/app.js',
            'resources/js/vue-app.js',
            'resources/scripts/**/*.js',
            'scripts/**/*.js',
            'postcss.config.js',
            'vite.config.js',
        ],
        languageOptions: {
            globals: {
                $: 'readonly',
                AOS: 'readonly',
                GLightbox: 'readonly',
                Swiper: 'readonly',
                Vue: 'readonly',
                axios: 'readonly',
                module: 'readonly',
                require: 'readonly',
            },
        },
    },
    eslint.configs.recommended,
    ...vue.configs['flat/recommended'],
    {
        files: ['**/*.{js,mjs,vue}'],
        languageOptions: { globals },
        plugins: { jsdoc },
        rules: {
            'no-var': 'error',
            'prefer-const': 'error',
            eqeqeq: ['error', 'always'],
            'no-unused-vars': ['error', { argsIgnorePattern: '^_' }],
            'vue/component-name-in-template-casing': ['error', 'PascalCase'],
            'vue/define-macros-order': [
                'error',
                { order: ['defineOptions', 'defineProps', 'defineEmits'] },
            ],
            'vue/multi-word-component-names': 'off',
            'jsdoc/check-alignment': 'error',
            'jsdoc/check-tag-names': 'error',
            'jsdoc/no-undefined-types': 'off',
            'jsdoc/require-description': 'error',
            'jsdoc/require-jsdoc': [
                'warn',
                {
                    require: {
                        ArrowFunctionExpression: true,
                        ClassDeclaration: true,
                        FunctionDeclaration: true,
                        MethodDefinition: true,
                    },
                },
            ],
        },
    },
    // Prettier ist für die Formatierung verbindlich; ESLint prüft nur noch
    // fachliche und semantische Regeln.
    prettier,
]
