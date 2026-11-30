import type { NextConfig } from "next";
const config: NextConfig = {
  poweredByHeader: false,
  allowedDevOrigins: ["127.0.0.1"],
  async rewrites() {
    const backend = process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8080";
    return [
      { source: "/api/:path*", destination: `${backend}/api/:path*` },
      { source: "/sanctum/:path*", destination: `${backend}/sanctum/:path*` },
    ];
  },
  transpilePackages: [
    "@propertyradar/design-tokens",
    "@propertyradar/api-client",
    "@propertyradar/shared-types",
    "@propertyradar/validation",
  ],
};
export default config;
