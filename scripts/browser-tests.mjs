import { spawnSync } from "node:child_process";
import { readFileSync } from "node:fs";
const env = { ...process.env, API_INTERNAL_URL: "http://127.0.0.1:8188" };
function run(command, args, options = {}) {
  const result = spawnSync(command, args, {
    stdio: "inherit",
    env,
    shell: process.platform === "win32" && command === "pnpm",
    ...options,
  });
  if (result.status !== 0)
    throw new Error(`${command} exited ${result.status}`);
}
try {
  run("docker", [
    "compose",
    "up",
    "-d",
    "--wait",
    "postgres",
    "redis",
    "mailpit",
  ]);
  const existing = spawnSync(
    "docker",
    [
      "compose",
      "exec",
      "-T",
      "postgres",
      "psql",
      "-U",
      "propertyradar",
      "-d",
      "postgres",
      "-tAc",
      "SELECT 1 FROM pg_database WHERE datname='propertyradar_browser_test'",
    ],
    { encoding: "utf8" },
  );
  if (existing.status !== 0)
    throw new Error("Unable to inspect browser-test database.");
  if (existing.stdout.trim() !== "1")
    run("docker", [
      "compose",
      "exec",
      "-T",
      "postgres",
      "createdb",
      "-U",
      "propertyradar",
      "propertyradar_browser_test",
    ]);
  run("docker", [
    "compose",
    "--profile",
    "browser-tests",
    "up",
    "-d",
    "--build",
    "--wait",
    "--wait-timeout",
    "180",
    "browser-api",
    "browser-queue",
  ]);
  // Regenerate fixtures on repeat test runs, including when containers are already running.
  run("docker", [
    "compose",
    "exec",
    "-T",
    "browser-api",
    "php",
    "tests/Browser/bootstrap.php",
  ]);
  if (!process.argv.includes("--skip-build")) run("pnpm", ["build"]);
  // Next.js embeds rewrites at build time. A normal build targets the normal
  // local API, so never run browser mutations unless both builds target the
  // isolated browser-test API, including when --skip-build is used.
  for (const app of ["web", "admin"]) {
    const manifest = JSON.parse(readFileSync(`apps/${app}/.next/routes-manifest.json`, "utf8"));
    const rules = manifest.rewrites?.afterFiles ?? [];
    for (const source of ["/api/:path*", "/sanctum/:path*"]) {
      const rule = rules.find((item) => item.source === source);
      if (rule?.destination !== `${env.API_INTERNAL_URL}${source}`)
        throw new Error(`${app} build does not target the isolated browser API; rebuild without --skip-build.`);
    }
  }
  run("pnpm", ["exec", "playwright", "test", ...process.argv.slice(2)]);
} catch (error) {
  console.error(error.message);
  process.exitCode = 1;
} finally {
  const result = spawnSync(
    "docker",
    [
      "compose",
      "--profile",
      "browser-tests",
      "stop",
      "browser-queue",
      "browser-api",
    ],
    { stdio: "inherit" },
  );
  if (result.status !== 0) process.exitCode = 1;
}
