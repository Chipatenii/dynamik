import react from 'eslint-plugin-react';
import reactHooks from 'eslint-plugin-react-hooks';
import { defineConfig, globalIgnores } from 'eslint/config';
import tseslint from 'typescript-eslint';

export default defineConfig([
    globalIgnores([
        'vendor/**',
        'node_modules/**',
        'public/**',
        'bootstrap/ssr/**',
        'storage/**',
        '*.config.js',
        '*.config.ts',
    ]),
    {
        files: ['resources/js/**/*.{ts,tsx}'],
        extends: [
            tseslint.configs.strictTypeChecked,
            react.configs.flat.recommended,
            react.configs.flat['jsx-runtime'],
            reactHooks.configs.flat.recommended,
        ],
        languageOptions: {
            parserOptions: {
                projectService: true,
                tsconfigRootDir: import.meta.dirname,
            },
        },
        settings: {
            react: {
                version: 'detect',
            },
        },
        rules: {
            // CLAUDE.md section 6, rule 10: never output unescaped content.
            'react/no-danger': 'error',
            // TypeScript checks props, so runtime prop-types are not used.
            'react/prop-types': 'off',
        },
    },
]);
