(() => {
    "use strict";

    const config = window.NexaPageBuilder;
    const root = document.getElementById("nexa-page-builder-app");

    if (!config || !root || !config.pageId) return;

    // WordPress supplies cookie authentication, REST nonce and permalink handling.
    const pagePath = `/nexa/v1/pages/${config.pageId}`;
    const expectedVersions = () => ({
        expectedDraftVersion: state.page.draftVersion,
        expectedWorkflowVersion: state.page.workflowVersion
    });

    const state = {
        page: null,
        sections: [],
        dirty: false,
        saving: false,
        editing: null,
        beforeEdit: null,
        formDirty: false,
        error: "",
        notice: ""
    };

    const types = {
        hero: {
            label: "Hero",
            fields: [["heading", "Heading", true], ["eyebrow", "Eyebrow"], ["description", "Description", false, true]]
        },
        intro: {
            label: "Introduction",
            fields: [["heading", "Heading", true], ["body", "Body", true, true]]
        },
        story: {
            label: "Story",
            fields: [["heading", "Heading", true], ["body", "Body", true, true]]
        },
        cta: {
            label: "Call to action",
            fields: [["heading", "Heading", true], ["description", "Description", true, true], ["buttonLabel", "Button label", true], ["buttonUrl", "Button URL", true]]
        },
        contact_details: {
            label: "Contact details",
            fields: [["email", "Email", true], ["location", "Location", true], ["phone", "Phone"]]
        },
        services: {
            label: "Services",
            fields: [["heading", "Heading"]]
        },
        values: {
            label: "Values",
            fields: [["heading", "Heading"]]
        }
    };

    const esc = (value) => String(value ?? "").replace(/[&<>"']/g, c => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;"
    })[c]);

    const makeId = (type) => {
        const base = type.replace(/[^a-zA-Z0-9_-]/g, "-");
        let id = base + "-" + Math.random().toString(36).slice(2, 9);
        while (state.sections.some(s => s.id === id)) {
            id = base + "-" + Math.random().toString(36).slice(2, 9);
        }
        return id;
    };

    const blankData = (type) => {
        if (type === "services" || type === "values") return { items: [] };
        if (type === "hero") return { heading: "" };
        if (type === "intro" || type === "story") return { heading: "", body: "" };
        if (type === "cta") return { heading: "", description: "", buttonLabel: "", buttonUrl: "" };
        if (type === "contact_details") return { email: "", location: "" };
        return {};
    };

    const field = (key, label, value, required = false, multiline = false) => `
        <label class="nexa-field">
            <span>${esc(label)}${required ? " *" : ""}</span>
            ${multiline
                ? `<textarea name="${esc(key)}" rows="4" ${required ? "required" : ""}>${esc(value)}</textarea>`
                : `<input name="${esc(key)}" value="${esc(value)}" ${required ? "required" : ""}>`}
        </label>`;

    const itemEditor = (section) => {
        const items = Array.isArray(section.data.items) ? section.data.items : [];
        const isServices = section.type === "services";

        return `
            <div class="nexa-items">
                <h3>${isServices ? "Service items" : "Value items"}</h3>
                ${items.map((item, index) => `
                    <fieldset class="nexa-item" data-item="${index}">
                        <legend>${isServices ? "Service" : "Value"} ${index + 1}</legend>
                        ${field("title", "Title", item.title, true)}
                        ${isServices ? `
                            <label class="nexa-field">
                                <span>Format</span>
                                <select name="format">
                                    <option value="compact" ${item.subtitle === undefined ? "selected" : ""}>Compact</option>
                                    <option value="expanded" ${item.subtitle !== undefined ? "selected" : ""}>Expanded</option>
                                </select>
                            </label>
                            ${item.subtitle === undefined ? "" : `
                                <div class="nexa-expanded">${field("subtitle", "Subtitle", item.subtitle, true)}</div>
                            `}
                        ` : ""}
                        ${field("description", "Description", item.description, true, true)}
                        ${isServices && item.subtitle !== undefined ? `
                            <div class="nexa-capabilities">
                                <strong>Capabilities</strong>
                                ${(item.capabilities || []).map((capability, ci) => `
                                    <div class="nexa-capability">
                                        <input name="capability" value="${esc(capability)}" aria-label="Capability ${ci + 1}">
                                        <button type="button" class="button nexa-remove-capability">Remove</button>
                                    </div>
                                `).join("")}
                                <button type="button" class="button nexa-add-capability">Add capability</button>
                            </div>
                        ` : ""}
                        <button type="button" class="button nexa-remove-item">Remove item</button>
                    </fieldset>
                `).join("")}
                <button type="button" class="button nexa-add-item">Add ${isServices ? "service" : "value"}</button>
            </div>`;
    };

    const renderEditor = () => {
        const section = state.sections.find(s => s.id === state.editing);
        if (!section) return "";

        const definition = types[section.type];
        let html = `<section class="nexa-editor"><h2>Edit: ${esc(definition.label)}</h2>
            <form id="nexa-section-form">`;

        definition.fields.forEach(([key, label, required, multiline]) => {
            html += field(key, label, section.data[key] || "", !!required, !!multiline);
        });

        if (section.type === "services" || section.type === "values") {
            html += itemEditor(section);
        }

        html += `<p>
            <button class="button button-primary" type="submit">Apply changes</button>
            <button class="button" type="button" id="nexa-cancel-edit">Cancel</button>
        </p></form></section>`;

        return html;
    };

    const render = () => {
        if (!state.page) {
            root.textContent = state.error || "Loading draft…";
            return;
        }
        const page = state.page;
        const status = state.dirty ? "Unsaved changes" : page.draftVersion ? "Draft " + page.draftVersion : "Initial content";
        const canSave = page.canSave && (state.dirty || !page.draftVersion);
        const busy = state.saving || state.editing;
        root.innerHTML = `
            <style>
                #nexa-page-builder-app { max-width: 1100px; }
                .nexa-toolbar,.nexa-actions { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
                .nexa-section,.nexa-editor { background:#fff; border:1px solid #dcdcde; padding:16px; margin:14px 0; border-radius:6px; }
                .nexa-section-head { display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; }
                .nexa-field { display:block; margin:12px 0; }
                .nexa-field span { display:block; font-weight:600; margin-bottom:5px; }
                .nexa-field input,.nexa-field textarea,.nexa-field select { width:100%; max-width:650px; }
                .nexa-item { border:1px solid #dcdcde; padding:12px; margin:12px 0; }
                .nexa-capability { display:flex; gap:8px; margin:8px 0; max-width:650px; }
                .nexa-capability input { flex:1; }
                .nexa-error { color:#b32d2e; font-weight:600; }
                .nexa-notice { color:#008a20; font-weight:600; }
                .nexa-muted { color:#646970; }
                .nexa-section h3 { margin-top:0; }
            </style>
            <div class="nexa-toolbar">
                <strong>${esc(state.page?.title || "Page")}</strong>
                <span class="nexa-muted">${esc(status)}</span>
                <strong>${esc(page.state.replaceAll("_", " "))}</strong>
                ${page.canSave ? `<button class="button button-primary" id="nexa-save" ${busy || !canSave ? "disabled" : ""}>Save draft</button>` : ""}
                ${page.canSubmit ? `<button class="button" id="nexa-submit" ${busy || state.dirty ? "disabled" : ""}>Submit for review</button>` : ""}
                ${page.canCancel ? `<button class="button" id="nexa-cancel" ${busy ? "disabled" : ""}>Cancel submission</button>` : ""}
            </div>
            ${page.feedback ? `<p style="white-space:pre-wrap"><strong>Review feedback</strong> ${esc(page.feedback)}</p>` : ""}
            ${state.editing ? "<p>Apply or cancel the section edit before saving.</p>" : ""}
            ${state.saving ? "<p>Updating…</p>" : ""}
            ${state.error ? `<p class="nexa-error" role="alert">${esc(state.error)}</p>` : ""}
            ${state.notice ? `<p class="nexa-notice" role="status">${esc(state.notice)}</p>` : ""}
            <fieldset ${state.saving || state.editing || !page.canSave ? "disabled" : ""}>
            <div class="nexa-toolbar">
                <label for="nexa-new-type">Add section</label>
                <select id="nexa-new-type">
                    ${Object.entries(types).map(([key, value]) => `<option value="${key}">${esc(value.label)}</option>`).join("")}
                </select>
                <button class="button" id="nexa-add-section" ${state.sections.length >= 50 ? "disabled" : ""}>Add section</button>
            </div>
            <div id="nexa-sections">
                ${state.sections.map((section, index) => `
                    <article class="nexa-section" data-section="${esc(section.id)}">
                        <div class="nexa-section-head">
                            <div>
                                <h3>${index + 1}. ${esc(types[section.type]?.label || section.type)}</h3>
                                <p class="nexa-muted">${esc(section.id)} · ${section.visible ? "Visible" : "Hidden"}</p>
                            </div>
                            <div class="nexa-actions">
                                <button class="button nexa-edit">Edit</button>
                                <button class="button nexa-toggle">${section.visible ? "Hide" : "Show"}</button>
                                <button class="button nexa-up" ${index === 0 ? "disabled" : ""}>Move up</button>
                                <button class="button nexa-down" ${index === state.sections.length - 1 ? "disabled" : ""}>Move down</button>
                                <button class="button nexa-delete">Delete</button>
                            </div>
                        </div>
                    </article>
                `).join("")}
            </div>
            </fieldset>
            ${renderEditor()}
        `;

        bindEvents();
    };

    const markDirty = () => {
        state.dirty = true;
        state.error = "";
        state.notice = "";
    };

    const bindEvents = () => {
        const beginEdit = () => {
            // Item controls capture partial edits before re-rendering the form.
            // Keep the previous draft in memory so Cancel also undoes those edits.
            state.beforeEdit = { sections: structuredClone(state.sections), dirty: state.dirty };
        };
        root.querySelector("#nexa-add-section")?.addEventListener("click", () => {
            if (state.sections.length >= 50) return;
            beginEdit();
            const type = root.querySelector("#nexa-new-type").value;
            state.sections.push({
                id: makeId(type),
                type,
                visible: true,
                order: state.sections.length,
                data: blankData(type)
            });
            state.editing = state.sections[state.sections.length - 1].id;
            markDirty();
            render();
        });

        root.querySelectorAll(".nexa-section").forEach(card => {
            const id = card.dataset.section;
            const index = state.sections.findIndex(s => s.id === id);

            card.querySelector(".nexa-edit").addEventListener("click", () => {
                beginEdit();
                state.editing = id;
                render();
            });

            card.querySelector(".nexa-toggle").addEventListener("click", () => {
                state.sections[index].visible = !state.sections[index].visible;
                markDirty();
                render();
            });

            card.querySelector(".nexa-up").addEventListener("click", () => move(index, -1));
            card.querySelector(".nexa-down").addEventListener("click", () => move(index, 1));

            card.querySelector(".nexa-delete").addEventListener("click", () => {
                if (!window.confirm("Delete this section? This takes effect when you save the draft.")) return;
                state.sections.splice(index, 1);
                normalizeOrder();
                if (state.editing === id) state.editing = null;
                markDirty();
                render();
            });
        });

        root.querySelector("#nexa-cancel-edit")?.addEventListener("click", () => {
            Object.assign(state, state.beforeEdit);
            state.beforeEdit = null;
            state.formDirty = false;
            state.editing = null;
            render();
        });

        const captureEditorForm = () => {
            const section = state.sections.find(s => s.id === state.editing);
            const form = root.querySelector("#nexa-section-form");
            if (!section || !form) return null;

            const data = {};
            form.querySelectorAll("[name]").forEach(element => {
                if (element.closest(".nexa-item")) return;

                const key = element.name;
                if (!key || key === "capability" || key === "format") return;

                data[key] = String(element.value).trim();
            });

            if (section.type === "services" || section.type === "values") {
                const items = [];

                form.querySelectorAll(".nexa-item").forEach(item => {
                    const title = item.querySelector('[name="title"]').value.trim();
                    const description = item.querySelector('[name="description"]').value.trim();

                    if (section.type === "values") {
                        items.push({ title, description });
                    } else {
                        const format = item.querySelector('[name="format"]').value;

                        if (format === "expanded") {
                            const subtitle = item.querySelector('[name="subtitle"]').value.trim();
                            const capabilities = Array.from(
                                item.querySelectorAll('[name="capability"]')
                            ).map(el => el.value.trim());

                            items.push({ title, subtitle, description, capabilities });
                        } else {
                            items.push({ title, description });
                        }
                    }
                });

                data.items = items;
            }

            section.data = data;
            return section;
        };

        root.querySelector("#nexa-section-form")?.addEventListener("input", () => {
            state.formDirty = true;
        });
        root.querySelector("#nexa-section-form")?.addEventListener("submit", event => {
            event.preventDefault();

            if (!captureEditorForm()) return;

            markDirty();
            state.beforeEdit = null;
            state.formDirty = false;
            state.editing = null;
            render();
        });

        root.querySelectorAll(".nexa-add-item").forEach(button => {
            button.addEventListener("click", () => {
                const section = captureEditorForm();
                if (!section || section.data.items.length >= 30) return;

                section.data.items.push({ title: "", description: "" });
                markDirty();
                render();
            });
        });

        root.querySelectorAll(".nexa-remove-item").forEach(button => {
            button.addEventListener("click", () => {
                const item = button.closest(".nexa-item");
                const itemIndex = Array.from(
                    root.querySelectorAll(".nexa-item")
                ).indexOf(item);

                const section = captureEditorForm();
                if (!section || itemIndex < 0) return;

                section.data.items.splice(itemIndex, 1);
                markDirty();
                render();
            });
        });

        root.querySelectorAll('.nexa-item [name="format"]').forEach(select => {
            select.addEventListener("change", () => {
                const item = select.closest(".nexa-item");
                const expanded = select.value === "expanded";
                let container = item.querySelector(".nexa-expanded");
                if (expanded && !container) {
                    container = document.createElement("div");
                    container.className = "nexa-expanded";
                    container.innerHTML = field("subtitle", "Subtitle", "", true);
                    select.closest("label").after(container);
                    const capabilities = document.createElement("div");
                    capabilities.className = "nexa-capabilities";
                    capabilities.innerHTML = '<strong>Capabilities</strong><div class="nexa-capability"><input name="capability" aria-label="Capability 1"><button type="button" class="button nexa-remove-capability">Remove</button></div><button type="button" class="button nexa-add-capability">Add capability</button>';
                    container.after(capabilities);
                    bindItemButtons(item);
                } else if (!expanded) {
                    item.querySelector(".nexa-expanded")?.remove();
                    item.querySelector(".nexa-capabilities")?.remove();
                }
            });
        });

        root.querySelector("#nexa-save")?.addEventListener("click", save);
        root.querySelector("#nexa-submit")?.addEventListener("click", () => transition(false));
        root.querySelector("#nexa-cancel")?.addEventListener("click", () => transition(true));
        root.querySelectorAll(".nexa-item").forEach(bindItemButtons);
    };

    const bindItemButtons = (item) => {
        const addButton = item.querySelector(".nexa-add-capability");

        if (addButton) {
            addButton.onclick = () => {
                const container = item.querySelector(".nexa-capabilities");
                if (container.querySelectorAll('[name="capability"]').length >= 20) return;
                state.formDirty = true;

                const row = document.createElement("div");
                row.className = "nexa-capability";
                row.innerHTML = '<input name="capability" aria-label="Capability"><button type="button" class="button nexa-remove-capability">Remove</button>';

                container.querySelector(".nexa-add-capability").before(row);
                bindItemButtons(item);
            };
        }

        item.querySelectorAll(".nexa-remove-capability").forEach(button => {
            button.onclick = () => {
                state.formDirty = true;
                button.closest(".nexa-capability").remove();
            };
        });
    };

    const move = (index, offset) => {
        const target = index + offset;
        if (target < 0 || target >= state.sections.length) return;
        [state.sections[index], state.sections[target]] = [state.sections[target], state.sections[index]];
        normalizeOrder();
        markDirty();
        render();
    };

    const normalizeOrder = () => {
        state.sections.forEach((section, index) => section.order = index);
    };

    const validate = () => {
        if (state.sections.length > 50) return "A page cannot contain more than 50 sections.";

        for (const section of state.sections) {
            const data = section.data;
            for (const [key, label, required] of types[section.type].fields) {
                if (required && !String(data[key] || "").trim()) return `${label} is required in section ${section.id}.`;
            }

            if (section.type === "services" || section.type === "values") {
                if (data.items.length > 30) return "A section cannot contain more than 30 items.";
                for (const item of data.items) {
                    if (!item.title.trim() || !item.description.trim()) return "Every item needs a title and description.";
                    if (section.type === "services" && item.subtitle !== undefined) {
                        if (!item.subtitle.trim()) return "Expanded services need a subtitle.";
                        if (!item.capabilities.length || item.capabilities.length > 20 || item.capabilities.some(v => !v.trim())) {
                            return "Expanded services need between 1 and 20 non-empty capabilities.";
                        }
                    }
                }
            }
        }
        return "";
    };

    async function save() {
        if (state.saving || state.editing || !state.page.canSave) return;
        const validation = validate();
        if (validation) {
            state.error = validation;
            render();
            return;
        }

        state.saving = true;
        state.error = "";
        render();

        try {
            const result = await wp.apiFetch({
                path: pagePath + "/draft",
                method: "PUT",
                data: { sections: state.sections, ...expectedVersions() }
            });

            state.page = result.page;
            state.sections = result.page.sections;
            state.dirty = false;
            state.notice = "Draft saved.";
        } catch (error) {
            state.error = error.message || "An unexpected error occurred.";
        } finally {
            state.saving = false;
            render();
        }
    }

    async function transition(cancel) {
        if (state.saving || state.editing || state.dirty) return;
        const page = state.page;
        const message = cancel ? `Cancel submission of revision #${page.revisionId}?` : `Submit saved draft ${page.draftVersion} for review?`;
        if (!window.confirm(message)) return;
        state.saving = true;
        state.notice = state.error = "";
        render();
        try {
            await wp.apiFetch({
                path: cancel ? `/nexa/v1/workflow/revisions/${page.revisionId}/cancel` : pagePath + "/submit",
                method: "POST",
                data: cancel
                    ? { expectedWorkflowVersion: page.workflowVersion, contentHash: page.contentHash }
                    : expectedVersions()
            });
            state.notice = cancel ? "Submission cancelled." : "Submitted for review.";
            state.page = null;
            await load();
        } catch (error) {
            state.error = error.message || "Unable to update submission.";
        } finally {
            state.saving = false;
            render();
        }
    }

    async function load() {
        try {
            const result = await wp.apiFetch({ path: pagePath + "/draft", cache: "no-store" });
            state.page = result.page;
            state.sections = result.page.sections.map(section => structuredClone(section));
            render();
        } catch (error) {
            state.error = error.message || "Unable to load page content.";
            render();
        }
    }

    window.addEventListener("beforeunload", event => {
        if (!state.dirty && !state.formDirty) return;
        event.preventDefault();
        event.returnValue = "";
    });

    load();
})();

