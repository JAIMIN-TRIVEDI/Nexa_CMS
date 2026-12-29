(() => {
    "use strict";

    const root = document.getElementById("nexa-workflow");
    const config = window.NexaWorkflow;
    if (!root || !config) return;

    const controls = root.querySelector("fieldset");
    const status = root.querySelector('[role="status"]');
    const queues = root.querySelector("#nexa-queues");
    const picker = root.querySelector("#nexa-history-page");
    const history = root.querySelector("#nexa-history");
    const detail = root.querySelector("#nexa-revision");
    const actions = {
        claim: "Claim review",
        release: "Release review",
        "request-changes": "Request changes",
        approve: "Approve",
        return: "Return for changes",
        publish: "Publish",
        withdraw: "Withdraw",
        restore: "Restore",
        cancel: "Cancel submission"
    };

    const read = path => wp.apiFetch({ path: "/nexa/v1/" + path, cache: "no-store" });
    const eventsFor = async id => (await read(`pages/${id}/workflow-history`)).events;

    // Serialize selections and writes so a late response cannot replace the reviewed target.
    async function run(operation) {
        if (controls.disabled) return;
        controls.disabled = true;
        status.textContent = "Loading…";
        status.style.color = "";
        try {
            status.textContent = await operation() || "";
        } catch (error) {
            status.textContent = error.message || "Unable to load workflow data. Refresh to try again.";
            status.style.color = "#b32d2e";
            status.scrollIntoView({ block: "nearest" });
        } finally {
            controls.disabled = false;
        }
    }

    function add(parent, tag, text = "") {
        const node = document.createElement(tag);
        node.textContent = text;
        parent.append(node);
        return node;
    }

    function button(parent, label, handler) {
        const node = add(parent, "button", label);
        node.type = "button";
        node.className = "button";
        node.style.marginRight = "6px";
        node.onclick = () => run(handler);
    }

    function table(parent, labels) {
        const grid = add(parent, "table");
        grid.className = "widefat striped";
        const head = add(add(grid, "thead"), "tr");
        labels.forEach(label => add(head, "th", label));
        return add(grid, "tbody");
    }

    async function queue(title, path) {
        const { items } = await read("workflow/" + path);
        add(queues, "h2", title);
        if (!items.length) {
            add(queues, "p", "No pages in this queue.");
            return;
        }
        const rows = table(queues, ["Page", "State", "Reviewer", "Inspect revision"]);
        for (const item of items) {
            const row = add(rows, "tr");
            add(row, "td", `${item.title} (#${item.pageId})`);
            add(row, "td", item.state.replaceAll("_", " "));
            add(row, "td", item.claimedBy ? `User #${item.claimedBy}` : "—");
            const cell = add(row, "td");
            const current = item.revisionId;
            const published = item.publishedRevisionId;
            if (item.actions.includes("restore")) {
                button(cell, "Choose a revision", () => restoreOptions(item));
                continue;
            }
            const pendingActions = item.actions.filter(action => action !== "withdraw");
            if (current && (pendingActions.length || !item.actions.includes("withdraw"))) {
                button(cell, `Revision #${current}`, () => inspect(item, current, pendingActions));
            }
            if (published && item.actions.includes("withdraw")) {
                button(cell, `Live #${published}`, () => inspect(item, published, ["withdraw"]));
            }
        }
    }

    async function showHistory() {
        history.replaceChildren();
        detail.replaceChildren();
        if (!picker.value) return;
        const pageId = Number(picker.value);
        const events = await eventsFor(pageId);
        if (!events.length) {
            add(history, "p", "No workflow events recorded.");
            return;
        }
        const rows = table(history, ["Time (UTC)", "Actor", "Action", "Transition", "Reason", "Revision", "Evidence"]);
        for (const event of events) {
            const row = add(rows, "tr");
            add(row, "td", event.created_at);
            add(row, "td", `User #${event.actor_user_id}`);
            add(row, "td", event.action.replaceAll("_", " "));
            add(row, "td", `${event.from_state || "—"} → ${event.to_state || "—"}`);
            add(row, "td", event.reason || "").style.whiteSpace = "pre-wrap";
            const cell = add(row, "td");
            if (event.revision_id) {
                button(cell, `#${event.revision_id}`, () => inspect({ pageId }, event.revision_id, []));
            }
            const info = add(add(row, "td"), "details");
            add(info, "summary", `Event #${event.id}`);
            info.style.overflowWrap = "anywhere";
            add(info, "p", `Event UUID ${event.event_uuid}`);
            if (event.correlation_id) add(info, "p", `Request ${event.correlation_id}`);
            if (event.content_hash) add(info, "p", `SHA-256 ${event.content_hash}`);
        }
    }

    async function restoreOptions(item) {
        detail.replaceChildren();
        const events = await eventsFor(item.pageId);
        add(detail, "h2", `Previously published revisions of ${item.title}`);
        const ids = new Set(events.filter(event => event.action === "publish").map(event => event.revision_id));
        for (const id of ids) {
            button(detail, `Inspect #${id}`, () => inspect(item, id, ["restore"]));
        }
        if (!ids.size) add(detail, "p", "No previous publication found.");
        detail.focus();
    }

    async function inspect(item, id, available) {
        detail.replaceChildren();
        const { revision } = await read(`workflow/revisions/${id}`);
        if (revision.pageId !== Number(item.pageId) || revision.id !== Number(id)) {
            throw new Error("This revision does not match the page. Refresh the queue.");
        }
        add(detail, "h2", `${item.title || "Page #" + item.pageId} • Revision #${id}`);
        add(detail, "p", `Submitted by user #${revision.submittedBy} • ${revision.createdAt} UTC • Schema ${revision.payload.schemaVersion}`);
        add(detail, "code", `SHA-256 ${revision.contentHash}`);
        if (!revision.payload.sections.length) add(detail, "p", "This revision contains no sections.");
        for (const section of revision.payload.sections) {
            const card = add(detail, "article");
            card.className = "card";
            card.style.maxWidth = "900px";
            add(card, "h3", `${section.order} • ${section.type} • ${section.id} • ${section.visible ? "Visible" : "Hidden"}`);
            add(card, "pre", JSON.stringify(section.data, null, 2)).style.whiteSpace = "pre-wrap";
        }
        if (available.length) {
            const label = add(detail, "label", "Feedback or reason (required for changes or withdrawal)");
            const reason = add(label, "textarea");
            reason.className = "large-text";
            reason.rows = 3;
            const buttons = add(detail, "p");
            for (const action of available) {
                if (Object.hasOwn(actions, action)) {
                    button(buttons, actions[action], () => act(item, revision, action, reason.value.trim()));
                }
            }
        }
        detail.focus();
    }

    async function act(item, revision, action, reason) {
        if (["request-changes", "return", "withdraw"].includes(action) && !reason) {
            throw new Error("Enter feedback or a reason first.");
        }
        let question = `${actions[action]} for ${item.title}, revision #${revision.id}?`;
        if (action === "withdraw" && item.state !== "published") {
            question += " This will also stop the pending replacement workflow.";
        }
        if (!window.confirm(question)) return;
        const pageAction = action === "withdraw" || action === "restore";
        const target = pageAction ? `pages/${item.pageId}` : `workflow/revisions/${revision.id}`;
        const data = { expectedWorkflowVersion: item.workflowVersion, contentHash: revision.contentHash };
        if (pageAction) data.revisionId = revision.id;
        if (reason) data.reason = reason;
        await wp.apiFetch({ path: `/nexa/v1/${target}/${action}`, method: "POST", data });
        await refresh();
        status.scrollIntoView({ block: "nearest" });
        return `${actions[action]} succeeded for revision #${revision.id}.`;
    }

    async function refresh() {
        queues.replaceChildren();
        history.replaceChildren();
        detail.replaceChildren();
        if (Number(config.review)) await queue("Review queue", "review-queue");
        if (Number(config.publishing)) await queue("Publishing queue", "publishing-queue");
        await showHistory();
    }

    root.querySelector("#nexa-refresh").onclick = () => run(refresh);
    picker.onchange = () => run(showHistory);
    run(refresh);
})();
