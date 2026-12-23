module.exports = {
  parserOptions: {
    parser: "@babel/eslint-parser",
    requireConfigFile: false,
    ecmaVersion: "latest",
  },
  extends: ["plugin:prettier/recommended"],
  overrides: [{ files: ["*.mjs"], parserOptions: { sourceType: "module" } }],
};
