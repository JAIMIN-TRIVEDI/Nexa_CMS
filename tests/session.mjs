// Run against the isolated tmpfs fixture only, from the repository root.
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { randomBytes } from "node:crypto";

const run = "session-" + randomBytes(8).toString("hex");
const origin = "http://127.0.0.1:18085";
const scopes = ["admin", "editor", "reviewer", "publisher"];
const passwords = Object.fromEntries(scopes.map(key => [key, randomBytes(32).toString("hex")]));
let count = 0;
function check(label, condition) {
  assert.ok(condition, label);
  count++;
}
function fixture(action, scope = "admin") {
  const input = JSON.stringify({ run, action, scope, passwords: action === "create" ? passwords : undefined });
  return JSON.parse(execFileSync("docker", [
    "compose", "-f", "tests/compose.yaml", "exec", "-T", "wordpress", "php", "/tests/session-fixture.php",
  ], { input, encoding: "utf8" }));
}
async function login(key) {
  const res = await fetch(origin + "/wp-login.php", {
    method: "POST", redirect: "manual",
    headers: { Cookie: "wordpress_test_cookie=WP%20Cookie%20check" },
    body: new URLSearchParams({ log: key + "-" + run, pwd: passwords[key], testcookie: "1" }),
  });
  check(key + " login", res.status === 302);
  const cookie = res.headers.getSetCookie().find(line => line.startsWith("wordpress_logged_in_")
    && !line.includes("=deleted;"));
  check(key + " HTTP-only cookie", cookie && /;\s*HttpOnly/i.test(cookie));
  const Cookie = cookie.split(";")[0];
  const nonce = await fetch(origin + "/wp-admin/admin-ajax.php?action=rest-nonce", {
    headers: { Cookie }, redirect: "error",
  });
  const token = await nonce.text();
  check(key + " nonce", nonce.ok && /^[a-zA-Z0-9]{10}$/.test(token));
  return { Cookie, "X-WP-Nonce": token };
}
async function request(auth, path, status, data, method = data ? "POST" : "GET") {
  const res = await fetch(origin + "/?rest_route=/nexa/v1/" + path, {
    headers: { ...auth, "Content-Type": "application/json" }, method,
    body: JSON.stringify(data), redirect: "error",
  });
  check(method + " " + path + " expected " + status + " received " + res.status, res.status === status);
  return res.json();
}
async function inactive(auth) {
  // A valid login without a REST nonce also cannot be used to establish identity here.
  const res = await fetch(origin + "/wp-admin/admin-ajax.php?action=rest-nonce", {
    headers: { Cookie: auth.Cookie }, redirect: "error",
  });
  check("inactive session cannot obtain a fresh REST nonce", !res.ok && (await res.text()) === "0");
  await request(auth, history, 403);
}

const [page, other] = fixture("create");
check("uniform login failure messages", fixture("messages"));
const base = "pages/" + page + "/";
const history = base + "workflow-history";
const draft = base + "draft";
const [admin, editor, reviewer, publisher] = await Promise.all(scopes.map(login));
const secondEditor = await login("editor");
await request(admin, history, 200);
for (const [key, account] of Object.entries({ editor, reviewer, publisher })) {
  await request(account, history, 403);
  fixture("grant", key);
  await request(account, history, 200);
  await request(account, "pages/" + other + "/workflow-history", 403);
}
const tokens = { expectedDraftVersion: 0, expectedWorkflowVersion: 1 };
const write = { ...tokens, sections: [] };
await request({ Cookie: editor.Cookie, "X-WP-Nonce": secondEditor["X-WP-Nonce"] }, draft, 403, write, "PUT");
await request({ Cookie: editor.Cookie, "X-WP-Nonce": admin["X-WP-Nonce"] }, draft, 403, write, "PUT");
for (const account of [reviewer, publisher]) {
  await request(account, draft, 403, write, "PUT");
  await request(account, base + "submit", 403, tokens);
}
await request(editor, draft, 200, write, "PUT");
fixture("revoke", "editor");
await request(editor, draft, 403);
await request(editor, base + "submit", 403, { ...tokens, expectedDraftVersion: 1 });
fixture("grant", "editor");
const submitted = await request(editor, base + "submit", 200, { ...tokens, expectedDraftVersion: 1 });
const path = "workflow/revisions/" + submitted.revisionId;
function action(auth, suffix, previous, status) {
  return request(auth, path + "/" + suffix, status, {
    expectedWorkflowVersion: previous.workflowVersion, contentHash: submitted.contentHash,
  });
}
await action(publisher, "claim", submitted, 403);
const claim = await action(reviewer, "claim", submitted, 200);
fixture("revoke", "reviewer");
await request(reviewer, path, 403);
await action(reviewer, "approve", claim, 403);
await action(reviewer, "release", claim, 403);
fixture("grant", "reviewer");
const approval = await action(reviewer, "approve", claim, 200);
fixture("revoke", "publisher");
await action(publisher, "publish", approval, 403);
await request(publisher, path, 403);
fixture("grant", "publisher");
const published = await action(publisher, "publish", approval, 200);
const target = { revisionId: submitted.revisionId, contentHash: submitted.contentHash,
  expectedWorkflowVersion: published.workflowVersion, reason: "Session fixture" };
fixture("revoke", "publisher");
await request(publisher, base + "withdraw", 403, target);
const withdrawn = await request(admin, base + "withdraw", 200, target);
target.expectedWorkflowVersion = withdrawn.workflowVersion;
await request(publisher, base + "restore", 403, target);
fixture("grant", "publisher");
await request(publisher, base + "restore", 200, target);
fixture("demote", "publisher");
await inactive(publisher);
await request(await login("publisher"), history, 403);
fixture("direct", "reviewer");
await inactive(reviewer);
fixture("definition", "editor");
await inactive(editor);
await inactive(secondEditor);
await request(admin, history, 200);
const fresh = await login("editor");
await request(fresh, draft, 200);
fixture("expire", "editor");
await inactive(fresh);
fixture("logout");
await inactive(admin);
console.log(count, "session and scoped HTTP checks passed");
