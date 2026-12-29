import { chromium } from "playwright-core";
import assert from "node:assert/strict";
import { randomBytes } from "node:crypto";
import { execFileSync } from "node:child_process";

const origin = "http://127.0.0.1:18085";
const slug = "browser-" + randomBytes(6).toString("hex");
const users = ["author", "review"].map(role => ({
  login: role + slug, password: randomBytes(32).toString("hex")
}));
const id = Number(execFileSync("docker", [
  "compose", "-f", "tests/compose.yaml", "exec", "-T", "wordpress", "php", "/tests/http-fixture.php"
], { input: JSON.stringify({ slug, users }), encoding: "utf8" }));
assert.ok(id > 0);
const browser = await chromium.launch({ channel: "msedge", headless: true });
let checks = 0;
function verify(value) {
  assert.ok(value);
  checks++;
}
async function session(user, path) {
  const context = await browser.newContext({ baseURL: origin });
  await context.route("**/*", route => route.request().url().startsWith(origin + "/") ? route.continue() : route.abort());
  const page = await context.newPage();
  page.setDefaultTimeout(10000);
  page.on("dialog", dialog => dialog.accept());
  page.on("pageerror", error => console.error(error.message));
  await page.goto("/wp-login.php");
  await page.fill("#user_login", user.login);
  await page.fill("#user_pass", user.password);
  await page.click("#wp-submit");
  await page.waitForURL("**/wp-admin/**");
  await page.goto("/wp-admin/" + path);
  return page;
}

try {
  const p = await session(users[0], "edit.php?post_type=page&page=nexa-page-builder&page_id=" + id);
  const add = async type => {
    await p.selectOption("#nexa-new-type", type);
    await p.click("#nexa-add-section");
  };
  const apply = () => p.click("#nexa-section-form button[type=submit]");
  const save = async () => {
    await p.click("#nexa-save");
    await p.getByText("Draft saved.", { exact: true }).waitFor();
    await p.reload();
    await p.waitForSelector("#nexa-submit");
  };
  await add("services");
  await p.click(".nexa-add-item");
  await p.fill('[name=title]', "Compact");
  await p.fill('[name=description]', "Summary");
  await p.click(".nexa-add-item");
  const items = p.locator(".nexa-item");
  verify(await items.first().locator("[name=title]").inputValue() === "Compact");
  await items.last().locator("[name=format]").selectOption("expanded");
  for (const name of ["title", "description", "subtitle", "capability"]) {
    await items.last().locator("[name=" + name + "]").fill("Expanded " + name);
  }
  await p.click(".nexa-add-capability");
  await p.locator(".nexa-remove-capability").last().click();
  await apply();
  await add("hero");
  await p.fill("[name=heading]", "Ready");
  await apply();
  await p.locator(".nexa-up").last().click();
  await p.locator(".nexa-toggle").first().click();
  await save();
  verify((await p.locator(".nexa-section").first().innerText()).includes("Hidden"));
  await p.locator(".nexa-delete").first().click();
  await save();
  verify(await p.locator(".nexa-section").count() === 1);
  await p.click(".nexa-edit");
  verify(await items.count() === 2);
  verify(await p.inputValue("[name=capability]") === "Expanded capability");
  await p.click("#nexa-cancel-edit");
  await p.click("#nexa-submit");
  await p.waitForSelector("#nexa-cancel");
  verify(await p.locator("#nexa-save").count() === 0);
  const q = await session(users[1], "admin.php?page=nexa-workflow");
  for (const label of ["Claim review", "Approve", "Publish", "Withdraw", "Restore"]) {
    const row = q.locator("#nexa-queues tr").filter({ hasText: "(#" + id + ")" }).first();
    await row.getByRole("button").first().click();
    const detail = q.locator("#nexa-revision");
    if (label === "Restore") await detail.getByRole("button", { name: /Inspect/ }).click();
    const button = detail.getByRole("button", { name: label, exact: true });
    await button.waitFor();
    verify((await detail.innerText()).includes("Expanded capability"));
    if (label === "Withdraw") await detail.locator("textarea").fill("Fixture pause");
    await button.click();
    await q.getByText(label + " succeeded", { exact: false }).waitFor();
    const response = await fetch(origin + "/?rest_route=/nexa/v1/pages/" + slug);
    verify(response.status === (["Publish", "Restore"].includes(label) ? 200 : 404));
  }
  await q.selectOption("#nexa-history-page", String(id));
  await q.getByText("Fixture pause", { exact: true }).waitFor();
  verify(await q.locator("#nexa-history tbody tr").count() === 8);
  console.log(checks, "Edge workflow and builder checks passed");
} finally {
  await browser.close();
}
