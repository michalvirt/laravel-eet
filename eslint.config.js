import js from '@eslint/js';
import parser from '@babel/eslint-parser';
import hooks from 'eslint-plugin-react-hooks';
import globals from 'globals';

export default [
    { ...js.configs.recommended, files: ['*.config.js'] },
    {
        files: ['resources/js/**/*.{ts,tsx}', 'playwright.config.ts', 'tests/browser/**/*.ts'],
        languageOptions: {
            // Parse TS syntax without binding ESLint to a different TypeScript compiler.
            parser,
            parserOptions: {
                requireConfigFile: false,
                babelOptions: { parserOpts: { plugins: ['typescript', 'jsx'] } },
            },
            globals: globals.browser,
        },
        rules: {
            ...js.configs.recommended.rules,
            // The project's TS 7 typecheck covers names, types and unused bindings.
            'no-undef': 'off',
            'no-unused-vars': 'off',
        },
    },
    {
        files: ['resources/js/**/*.{ts,tsx}'],
        plugins: { 'react-hooks': hooks },
        rules: {
            'react-hooks/rules-of-hooks': 'error',
            'react-hooks/exhaustive-deps': 'error',
        },
    },
];
