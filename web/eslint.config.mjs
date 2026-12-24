// @ts-check
import withNuxt from './.nuxt/eslint.config.mjs'

export default withNuxt({
  rules: {
    // Long type unions start on the next line, as in the API types: "type A =" and then "| B".
    '@stylistic/operator-linebreak': ['error', 'before', { overrides: { '=': 'after' } }],
  },
})
