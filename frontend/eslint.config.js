// @ts-check
import js from "@eslint/js";
import eslintReact from "@eslint-react/eslint-plugin";
import vitest from "@vitest/eslint-plugin";
import prettier from "eslint-config-prettier/flat";
import jsxA11y from "eslint-plugin-jsx-a11y-x";
import reactHooks from "eslint-plugin-react-hooks";
import reactRefresh from "eslint-plugin-react-refresh";
import testingLibrary from "eslint-plugin-testing-library";
import { defineConfig, globalIgnores } from "eslint/config";
import globals from "globals";
import tseslint from "typescript-eslint";

export default defineConfig([
  globalIgnores([
    "dist",
    "dev-dist",
    "coverage",
    "playwright-report",
    "test-results",
  ]),
  {
    linterOptions: {
      reportUnusedDisableDirectives: "error",
      reportUnusedInlineConfigs: "error",
    },
  },
  {
    files: ["**/*.js"],
    extends: [js.configs.recommended],
    languageOptions: { globals: globals.node },
  },
  {
    files: ["**/*.{ts,tsx}"],
    extends: [
      js.configs.recommended,
      tseslint.configs.strictTypeChecked,
      tseslint.configs.stylisticTypeChecked,
      eslintReact.configs["strict-type-checked"],
      reactHooks.configs.flat["recommended-latest"],
      reactRefresh.configs.vite,
      jsxA11y.configs.strict,
    ],
    languageOptions: {
      globals: globals.browser,
      parserOptions: {
        projectService: true,
        tsconfigRootDir: import.meta.dirname,
      },
    },
    rules: {
      // Type safety beyond strict-type-checked.
      "@typescript-eslint/strict-boolean-expressions": [
        "error",
        { allowString: false, allowNumber: false, allowNullableObject: false },
      ],
      "@typescript-eslint/switch-exhaustiveness-check": [
        "error",
        { requireDefaultForNonUnion: true },
      ],
      "@typescript-eslint/explicit-function-return-type": [
        "error",
        { allowExpressions: true, allowTypedFunctionExpressions: true },
      ],
      "@typescript-eslint/explicit-module-boundary-types": "error",
      "@typescript-eslint/consistent-type-imports": [
        "error",
        { fixStyle: "inline-type-imports" },
      ],
      "@typescript-eslint/consistent-type-exports": "error",
      "@typescript-eslint/no-import-type-side-effects": "error",
      "@typescript-eslint/promise-function-async": "error",
      "@typescript-eslint/require-array-sort-compare": "error",
      "@typescript-eslint/prefer-readonly": "error",
      "@typescript-eslint/method-signature-style": "error",
      "@typescript-eslint/no-shadow": "error",
      "@typescript-eslint/no-loop-func": "error",
      "@typescript-eslint/default-param-last": "error",
      "@typescript-eslint/no-useless-empty-export": "error",
      "@typescript-eslint/no-unnecessary-qualifier": "error",
      "@typescript-eslint/no-magic-numbers": "off",
      // Clean code / SOLID guard rails.
      complexity: ["error", 10],
      "max-depth": ["error", 3],
      "max-params": ["error", 3],
      "max-lines": [
        "error",
        { max: 300, skipBlankLines: true, skipComments: true },
      ],
      "max-lines-per-function": [
        "error",
        { max: 80, skipBlankLines: true, skipComments: true },
      ],
      "max-nested-callbacks": ["error", 4],
      eqeqeq: ["error", "always"],
      curly: ["error", "all"],
      "no-console": "error",
      "no-alert": "error",
      "no-param-reassign": ["error", { props: true }],
      "no-nested-ternary": "error",
      "no-implicit-coercion": "error",
      "no-else-return": ["error", { allowElseIf: false }],
      "no-useless-rename": "error",
      "object-shorthand": ["error", "always"],
      "prefer-template": "error",
      "prefer-const": "error",
      "no-restricted-imports": [
        "error",
        {
          patterns: [
            {
              group: ["../*"],
              message: "Use the @/ alias instead of parent-relative imports.",
            },
            {
              group: ["axios"],
              importNamePattern: "^(?!AxiosError$|isAxiosError$).*",
              message: "Use the http client from @/lib/api/http.",
            },
          ],
        },
      ],
    },
  },
  {
    // shadcn/ui primitives are generated vendor code (`npx shadcn add`): variants are exported next to
    // components and return types are inferred. tsc strict still checks them; every other rule applies.
    files: ["src/components/ui/**/*.tsx"],
    rules: {
      "react-refresh/only-export-components": "off",
      "@typescript-eslint/explicit-function-return-type": "off",
      "@typescript-eslint/explicit-module-boundary-types": "off",
    },
  },
  {
    // Type scale (docs/design/screens.md): text-xs only for the bottom tab bar labels in MainNav, row meta lines,
    // kickers and form labels. shadcn primitives keep their own sizes. A lint rule, not a test: it sees new files on every run.
    files: ["src/**/*.{ts,tsx}"],
    ignores: [
      "src/components/ui/**",
      "src/app/MainNav.tsx",
      "**/*.test.{ts,tsx}",
    ],
    rules: {
      "no-restricted-syntax": [
        "error",
        {
          selector: "Literal[value=/\\btext-xs\\b/]",
          message:
            "text-xs is only allowed for the bottom tab bar labels (MainNav), row meta lines, kickers and form labels (docs/design/screens.md). Use text-sm or larger elsewhere.",
        },
        {
          selector: "TemplateElement[value.raw=/\\btext-xs\\b/]",
          message:
            "text-xs is only allowed for the bottom tab bar labels (MainNav), row meta lines, kickers and form labels (docs/design/screens.md). Use text-sm or larger elsewhere.",
        },
      ],
    },
  },
  {
    files: ["src/lib/api/**"],
    rules: { "no-restricted-imports": "off" },
  },
  {
    files: ["**/*.test.{ts,tsx}", "src/test/**"],
    extends: [vitest.configs.all, testingLibrary.configs["flat/react"]],
    rules: {
      "vitest/no-hooks": "off",
      "vitest/prefer-expect-assertions": "off",
      "vitest/require-hook": "off",
      "vitest/prefer-lowercase-title": "off",
      "vitest/require-mock-type-parameters": "off",
      "vitest/prefer-importing-vitest-globals": "off",
      "vitest/consistent-test-it": ["error", { fn: "it" }],
      // Conflicts with testing-library `findBy*` + jest-dom typings (matchers on `.resolves` are typed void).
      "vitest/prefer-expect-resolves": "off",
      "vitest/valid-title": ["error", { allowArguments: true }],
      "max-lines-per-function": "off",
      "max-nested-callbacks": "off",
    },
  },
  {
    files: ["src/test/setup.ts"],
    rules: { "vitest/require-top-level-describe": "off" },
  },
  {
    files: ["*.config.ts", "e2e/**/*.ts"],
    languageOptions: { globals: globals.node },
  },
  prettier,
]);
