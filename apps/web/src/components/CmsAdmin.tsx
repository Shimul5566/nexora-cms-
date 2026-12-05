"use client";

import { useEffect, useState, type FormEvent } from "react";

type ContentField = {
  id: string;
  key: string;
  label: string;
  field_type: string;
  required: boolean;
  localized: boolean;
  repeatable: boolean;
  position: number;
  validation: Record<string, unknown>;
  options: Record<string, unknown>;
  default_value: unknown;
};

type ContentType = {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  is_singleton: boolean;
  status: string;
  fields: ContentField[];
};

type Entry = {
  id: string;
  content_type_id: string;
  slug: string | null;
  status: string;
  publish_at: string | null;
  updated_at: string;
  localizations?: Array<{ locale: string; title: string | null; data: unknown }>;
  type?: { name: string; slug: string };
};

type Block = {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  category: string | null;
  block_layout: Record<string, unknown>;
};

export default function CmsAdmin() {
  const [tab, setTab] = useState<"types" | "entries" | "blocks">("entries");
  const [types, setTypes] = useState<ContentType[]>([]);
  const [entries, setEntries] = useState<Entry[]>([]);
  const [blocks, setBlocks] = useState<Block[]>([]);
  const [selectedTypeId, setSelectedTypeId] = useState("");
  const [selectedEntryId, setSelectedEntryId] = useState("");
  const [entryData, setEntryData] = useState<Record<string, unknown>>({});
  const [entryTitle, setEntryTitle] = useState("");
  const [entrySlug, setEntrySlug] = useState("");
  const [entryLocale, setEntryLocale] = useState("en");
  const [message, setMessage] = useState("");
  const [scheduleAt, setScheduleAt] = useState("");

  useEffect(() => {
    void loadAll();
  }, []);

  async function loadAll() {
    const [typeResponse, entryResponse, blockResponse] = await Promise.all([
      fetch("/api/cms/content-types"),
      fetch("/api/cms/entries"),
      fetch("/api/cms/blocks"),
    ]);
    if (typeResponse.ok) {
      const result = (await typeResponse.json()) as { content_types: ContentType[] };
      setTypes(result.content_types);
      if (!selectedTypeId && result.content_types[0]) setSelectedTypeId(result.content_types[0].id);
    }
    if (entryResponse.ok) {
      const result = (await entryResponse.json()) as { data: Entry[] };
      setEntries(result.data ?? []);
    }
    if (blockResponse.ok) {
      const result = (await blockResponse.json()) as { blocks: Block[] };
      setBlocks(result.blocks);
    }
  }

  async function createContentType(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const fields = [
      { key: "title", label: "Title", field_type: "text", required: true, localized: true },
      { key: "body", label: "Body", field_type: "rich_text", localized: true },
      { key: "excerpt", label: "Excerpt", field_type: "textarea", localized: true },
    ];
    const response = await fetch("/api/cms/content-types", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        name: form.get("name"),
        slug: form.get("slug"),
        description: form.get("description"),
        icon: form.get("icon"),
        is_singleton: form.get("is_singleton") === "on",
        fields,
      }),
    });
    const result = (await response.json()) as { message?: string };
    setMessage(response.ok ? "Content type created with title, body, and excerpt fields." : result.message ?? "Creation failed.");
    if (response.ok) await loadAll();
  }

  async function createEntry(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedTypeId) {
      setMessage("Select or create a content type first.");
      return;
    }
    const response = await fetch("/api/cms/entries", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        content_type_id: selectedTypeId,
        title: entryTitle,
        slug: entrySlug || undefined,
        locale: entryLocale,
        data: entryData,
      }),
    });
    const result = (await response.json()) as { message?: string; entry?: Entry };
    setMessage(response.ok ? "Draft created." : result.message ?? "Draft creation failed.");
    if (response.ok) {
      await loadAll();
      setEntryTitle("");
      setEntrySlug("");
      setEntryData({});
    }
  }

  async function loadEntry(entryId: string) {
    setSelectedEntryId(entryId);
    const response = await fetch(`/api/cms/entries/${entryId}`);
    if (!response.ok) return;
    const result = (await response.json()) as {
      entry: Entry & { localizations: Array<{ locale: string; title: string | null; data: unknown }> };
    };
    const localization = result.entry.localizations.find((item) => item.locale === entryLocale) ?? result.entry.localizations[0];
    setEntryTitle(localization?.title ?? "");
    setEntrySlug(result.entry.slug ?? "");
    setEntryLocale(localization?.locale ?? "en");
    setEntryData(typeof localization?.data === "object" && localization.data !== null
      ? localization.data as Record<string, unknown>
      : {});
  }

  async function saveEntry(publish = false) {
    if (!selectedEntryId) return;
    const response = await fetch(`/api/cms/entries/${selectedEntryId}`, {
      method: "PATCH",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        title: entryTitle,
        slug: entrySlug || null,
        locale: entryLocale,
        data: entryData,
        status: publish ? "published" : "draft",
        change_note: publish ? "Published from CMS editor" : "Draft edit",
      }),
    });
    if (!response.ok) {
      const result = (await response.json()) as { message?: string };
      setMessage(result.message ?? "Save failed.");
      return;
    }
    setMessage(publish ? "Entry published." : "Draft saved.");
    await loadAll();
  }

  async function scheduleEntry() {
    if (!selectedEntryId || !scheduleAt) return;
    const response = await fetch(`/api/cms/entries/${selectedEntryId}/schedule`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ publish_at: scheduleAt }),
    });
    setMessage(response.ok ? "Publishing scheduled." : "Schedule failed.");
  }

  async function restoreRevision(revisionId: string) {
    if (!selectedEntryId) return;
    const response = await fetch(`/api/cms/entries/${selectedEntryId}/revisions/${revisionId}/restore`, { method: "POST" });
    setMessage(response.ok ? "Revision restored." : "Restore failed.");
    if (response.ok) await loadEntry(selectedEntryId);
  }

  async function loadRevisions() {
    if (!selectedEntryId) return;
    const response = await fetch(`/api/cms/entries/${selectedEntryId}/revisions`);
    if (!response.ok) return;
    const result = (await response.json()) as { revisions: Array<{ id: string; version_number: number; change_note: string | null; created_at: string }> };
    setRevisions(result.revisions);
  }
  const [revisions, setRevisions] = useState<Array<{ id: string; version_number: number; change_note: string | null; created_at: string }>>([]);

  async function createBlock(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/cms/blocks", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        name: form.get("name"),
        slug: form.get("slug"),
        description: form.get("description"),
        category: form.get("category"),
        block_layout: { version: 1, children: [] },
      }),
    });
    const result = (await response.json()) as { message?: string };
    setMessage(response.ok ? "Reusable block created." : result.message ?? "Block creation failed.");
    if (response.ok) await loadAll();
  }

  function updateDynamicField(key: string, value: unknown) {
    setEntryData((current) => ({ ...current, [key]: value }));
  }

  const selectedType = types.find((type) => type.id === selectedTypeId);

  return (
    <main className="cms-admin">
      <header><h1>Content Manager</h1>{message && <p role="status">{message}</p>}</header>
      <nav className="tabs" aria-label="CMS sections">
        {(["entries", "types", "blocks"] as const).map((item) => (
          <button type="button" key={item} onClick={() => setTab(item)} className={tab === item ? "active" : ""}>
            {item === "types" ? "Content Types" : item[0].toUpperCase() + item.slice(1)}
          </button>
        ))}
      </nav>

      {tab === "types" && (
        <section>
          <h2>Custom post types & dynamic fields</h2>
          <form onSubmit={createContentType} className="grid-form">
            <label>Name<input name="name" required /></label>
            <label>Slug<input name="slug" pattern="[a-z0-9]+(-[a-z0-9]+)*" required /></label>
            <label>Icon<input name="icon" placeholder="file-text" /></label>
            <label className="wide">Description<textarea name="description" /></label>
            <label><input name="is_singleton" type="checkbox" /> Singleton</label>
            <button type="submit">Create content type</button>
          </form>
          {types.map((type) => (
            <article key={type.id} className="row">
              <div><strong>{type.name}</strong><small>{type.slug} · {type.status}</small></div>
              <ul>{type.fields.map((field) => <li key={field.id}>{field.label} ({field.field_type}){field.localized ? " · localized" : ""}{field.repeatable ? " · repeatable" : ""}</li>)}</ul>
            </article>
          ))}
        </section>
      )}

      {tab === "entries" && (
        <section className="entry-layout">
          <aside>
            <label>Content type
              <select value={selectedTypeId} onChange={(event) => setSelectedTypeId(event.target.value)}>
                {types.map((type) => <option key={type.id} value={type.id}>{type.name}</option>)}
              </select>
            </label>
            <form onSubmit={createEntry} className="new-entry">
              <h2>New entry</h2>
              <input value={entryTitle} onChange={(event) => setEntryTitle(event.target.value)} placeholder="Title" required />
              <input value={entrySlug} onChange={(event) => setEntrySlug(event.target.value)} placeholder="slug" pattern="[a-z0-9]+(-[a-z0-9]+)*" />
              <select value={entryLocale} onChange={(event) => setEntryLocale(event.target.value)}><option>en</option><option>bn</option><option>es</option><option>fr</option></select>
              <button type="submit">Create draft</button>
            </form>
            <h2>Entries</h2>
            <ul className="entry-list">
              {entries.map((entry) => (
                <li key={entry.id}>
                  <button type="button" onClick={() => void loadEntry(entry.id)} className={selectedEntryId === entry.id ? "active" : ""}>
                    {entry.slug ?? entry.id.slice(0, 8)} <small>{entry.status}</small>
                  </button>
                </li>
              ))}
            </ul>
          </aside>
          <article className="editor">
            {selectedEntryId ? (
              <>
                <label>Title<input value={entryTitle} onChange={(event) => setEntryTitle(event.target.value)} /></label>
                <label>Slug<input value={entrySlug} onChange={(event) => setEntrySlug(event.target.value)} pattern="[a-z0-9]+(-[a-z0-9]+)*" /></label>
                <label>Locale<select value={entryLocale} onChange={(event) => setEntryLocale(event.target.value)}><option>en</option><option>bn</option><option>es</option><option>fr</option></select></label>
                {selectedType?.fields.map((field) => (
                  <label key={field.id}>
                    {field.label}{field.required ? " *" : ""}
                    {field.field_type === "textarea" || field.field_type === "rich_text" ? (
                      <textarea
                        value={typeof entryData[field.key] === "string" ? String(entryData[field.key]) : ""}
                        onChange={(event) => updateDynamicField(field.key, event.target.value)}
                        rows={field.field_type === "rich_text" ? 12 : 5}
                        placeholder={field.field_type === "rich_text" ? "HTML or block-editor rich text…" : ""}
                      />
                    ) : field.field_type === "boolean" ? (
                      <input type="checkbox" checked={Boolean(entryData[field.key])} onChange={(event) => updateDynamicField(field.key, event.target.checked)} />
                    ) : field.field_type === "number" ? (
                      <input type="number" value={typeof entryData[field.key] === "number" ? entryData[field.key] as number : ""} onChange={(event) => updateDynamicField(field.key, Number(event.target.value))} />
                    ) : (
                      <input value={typeof entryData[field.key] === "string" ? String(entryData[field.key]) : ""} onChange={(event) => updateDynamicField(field.key, event.target.value)} />
                    )}
                  </label>
                ))}
                {Object.keys(entryData).filter((key) => !selectedType?.fields.some((field) => field.key === key)).map((key) => (
                  <label key={key}>{key}<input value={String(entryData[key] ?? "")} onChange={(event) => updateDynamicField(key, event.target.value)} /></label>
                ))}
                <div className="editor-actions">
                  <button type="button" onClick={() => void saveEntry(false)}>Save draft</button>
                  <button type="button" onClick={() => void saveEntry(true)}>Publish</button>
                  <input type="datetime-local" value={scheduleAt} onChange={(event) => setScheduleAt(event.target.value)} aria-label="Scheduled publish time" />
                  <button type="button" onClick={() => void scheduleEntry()}>Schedule</button>
                  <button type="button" onClick={() => void loadRevisions()}>Revisions</button>
                </div>
                {revisions.length > 0 && (
                  <section className="revisions"><h3>Revision history</h3>{revisions.map((revision) => (
                    <div key={revision.id}><span>v{revision.version_number} · {revision.change_note ?? "No note"}</span><button type="button" onClick={() => void restoreRevision(revision.id)}>Restore</button></div>
                  ))}</section>
                )}
              </>
            ) : <p>Select or create an entry.</p>}
          </article>
        </section>
      )}

      {tab === "blocks" && (
        <section>
          <h2>Reusable content blocks</h2>
          <form onSubmit={createBlock} className="grid-form">
            <label>Name<input name="name" required /></label>
            <label>Slug<input name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" /></label>
            <label>Category<input name="category" /></label>
            <label className="wide">Description<textarea name="description" /></label>
            <button type="submit">Create block</button>
          </form>
          {blocks.map((block) => (
            <article key={block.id} className="row"><div><strong>{block.name}</strong><small>{block.slug} · {block.category ?? "uncategorized"}</small></div><p>{block.description}</p></article>
          ))}
        </section>
      )}

      <style jsx>{`
        .cms-admin { max-width:1180px; margin:0 auto; padding:24px; font-family:Inter,system-ui,sans-serif; }
        header { display:flex; justify-content:space-between; align-items:center; }
        .tabs { display:flex; gap:8px; margin-bottom:16px; }
        .tabs button.active { background:#1d4ed8; color:white; }
        button,input,select,textarea { box-sizing:border-box; padding:8px; }
        .grid-form { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; max-width:850px; }
        .grid-form label,.editor label { display:grid; gap:5px; }
        .grid-form .wide { grid-column:1/-1; }
        .row { display:flex; justify-content:space-between; border:1px solid #dbe2ea; border-radius:8px; margin:8px 0; padding:12px; }
        .row small { display:block; }
        .entry-layout { display:grid; grid-template-columns:260px 1fr; gap:16px; }
        .entry-layout aside,.editor { border:1px solid #dbe2ea; border-radius:10px; padding:16px; }
        .entry-list { list-style:none; margin:0; padding:0; }
        .entry-list button { width:100%; display:flex; justify-content:space-between; margin:3px 0; }
        .entry-list button.active { background:#dbeafe; }
        .new-entry { display:grid; gap:7px; }
        .editor { display:grid; gap:10px; align-content:start; }
        .editor textarea { min-height:140px; }
        .editor-actions { display:flex; flex-wrap:wrap; gap:8px; }
        .revisions > div { display:flex; justify-content:space-between; padding:8px; border-top:1px solid #e2e8f0; }
        @media(max-width:760px){ .grid-form,.entry-layout{grid-template-columns:1fr}.row{display:grid}.editor-actions{display:grid} }
      `}</style>
    </main>
  );
}
