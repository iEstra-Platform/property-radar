import nextVitals from "eslint-config-next/core-web-vitals";
const config = [
  ...nextVitals,
  { settings: { next: { rootDir: ["apps/web/", "apps/admin/"] } } },
  {
    ignores: [
      "**/.next/**",
      "**/node_modules/**",
      "apps/api/**",
      "**/next-env.d.ts",
    ],
  },
];
export default config;
