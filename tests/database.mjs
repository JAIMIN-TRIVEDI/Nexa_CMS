// Run from the repository root after starting the isolated Compose project.
import { spawnSync } from "node:child_process";
import assert from "node:assert/strict";

let checks = 0;
function run(args, code, pattern) {
  const result = spawnSync("docker", ["compose", "-f", "tests/compose.yaml", ...args], {
    encoding: "utf8", timeout: 120000,
  });
  const output = result.stdout + result.stderr;
  if (result.status !== code || !pattern.test(output)) {
    // Keep container settings and diagnostics containing paths or credentials out of reports.
    throw Error(output.match(/Database check failed: [^\n]+/)?.[0] || "Unexpected database fixture result");
  }
  const passed = output.match(/(\d+) database (runtime|migrator) checks passed/);
  if (passed) {
    console.log(passed[0]);
    checks += Number(passed[1]);
  }
  return result.stdout;
}

const cli = "wp-content/plugins/nexa-cms/bin/migrate.php";
const runtime = ["exec", "-T", "wordpress", "php"];
run([...runtime, "/tests/database.php", "runtime"], 0, /database runtime checks passed/);
run([...runtime, cli, "--check"], 1, /Refusing execution/);
checks++;
run([...runtime, cli, "--apply", "--check"], 2, /Usage: migrate.php/);
checks++;

const migrator = run([
  "run", "--rm", "--no-deps", "-T", "--entrypoint", "/bin/bash", "setup", "-ec",
  "docker-ensure-installed.sh; php /tests/database.php migrator; php " + cli + " --check",
], 0, /database migrator checks passed/);
assert.ok(migrator.includes("Installed schema verification passed.") && migrator.includes("Schema version: 3"));
console.log(checks + 1, "total database checks passed");
