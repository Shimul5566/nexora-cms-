"use client";

import {
  useEffect,
  useMemo,
  useRef,
  useState,
  type CSSProperties,
  type DragEvent,
} from "react";

type WidgetNode = {
  id: string;
  type: string;
  props: Record<string, unknown>;
  children?: WidgetNode[];
};

type Layout = { version: number; children: WidgetNode[] };
type Page = {
  id: string;
  slug: string;
  locale: string;
  title: string;
  status: string;
  draft_layout: Layout;
  published_layout: Layout | null;
};

type Widget = {
  id: string | null;
  widget_key: string;
  name: string;
  configuration_schema: Record<string, unknown>;
  renderer: string;
  status: string;
};

type Region = {
  id: string;
  region_type: "header" | "footer";
  name: string;
  status: string;
  draft_layout: Layout;
  published_layout: Layout | null;
  conditions: Record<string, unknown>;
};

const palettes: Record<string, string[]> = {
  heading: ["text", "align", "level"],
  text: ["text", "align"],
  button: ["text", "url", "variant", "align"],
  image: ["src", "alt", "width", "height"],
  columns: ["columnCount", "gap"],
  spacer: ["height"],
  section: ["background", "padding", "columns"],
};

const defaultProps: Record<string, Record<string, unknown>> = {
  heading: { text: "A beautiful heading", level: "h2", align: "left" },
  text: { text: "Add compelling content here.", align: "left" },
  button: { text: "Learn more", url: "#", variant: "primary", align: "left" },
  image: { src: "", alt: "Image description", width: 800, height: 450 },
  columns: { columnCount: 2, gap: 24 },
  spacer: { height: 48 },
  section: { background: "#ffffff", padding: 32, columns: 1 },
};

function makeNode(type: string): WidgetNode {
  return {
    id: crypto.randomUUID(),
    type,
    props: { ...defaultProps[type], binding: "" },
  };
}

function getText(value: unknown, fallback = "") {
  return typeof value === "string" ? value : fallback;
}

export default function VisualBuilder() {
  const [pages, setPages] = useState<Page[]>([]);
  const [activePage, setActivePage] = useState<Page | null>(null);
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [device, setDevice] = useState<"desktop" | "tablet" | "mobile">("desktop");
  const [widgets, setWidgets] = useState<Widget[]>([]);
  const [theme, setTheme] = useState<Record<string, unknown>>({});
  const [regions, setRegions] = useState<Region[]>([]);
  const [panel, setPanel] = useState<"structure" | "theme" | "regions">("structure");
  const [message, setMessage] = useState("");
  const [history, setHistory] = useState<Layout[]>([]);
  const [future, setFuture] = useState<Layout[]>([]);
  const saveTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    void Promise.all([
      fetch("/api/builder/widgets").then((r) => r.json()) as Promise<{ widgets: Widget[] }>,
      fetch("/api/builder/pages").then((r) => r.json()) as Promise<{ pages: Page[] }>,
      fetch("/api/builder/theme").then((r) => r.json()) as Promise<{ theme: Record<string, unknown> }>,
      fetch("/api/builder/regions").then((r) => r.json()) as Promise<{ regions: Region[] }>,
    ]).then(([widgetData, pageData, themeData, regionData]) => {
      setWidgets(widgetData.widgets);
      setTheme(themeData.theme);
      setRegions(regionData.regions);
      setPages(pageData.pages);
      if (pageData.pages[0]) setActivePage(pageData.pages[0]);
    }).catch(() => setMessage("Unable to load builder data."));
  }, []);

  const selected = useMemo(() => {
    if (!activePage || !selectedId) return null;
    const find = (nodes: WidgetNode[]): WidgetNode | null => {
      for (const node of nodes) {
        if (node.id === selectedId) return node;
        const match = node.children ? find(node.children) : null;
        if (match) return match;
      }
      return null;
    };
    return find(activePage.draft_layout.children);
  }, [activePage, selectedId]);

  function commitLayout(layout: Layout) {
    if (!activePage) return;
    setHistory((items) => [...items.slice(-30), activePage.draft_layout]);
    setFuture([]);
    setActivePage({ ...activePage, draft_layout: layout });
  }

  function undo() {
    if (!activePage || history.length === 0) return;
    const previous = history[history.length - 1];
    setFuture((items) => [activePage.draft_layout, ...items].slice(0, 30));
    setHistory((items) => items.slice(0, -1));
    setActivePage({ ...activePage, draft_layout: previous });
  }

  function redo() {
    if (!activePage || future.length === 0) return;
    const next = future[0];
    setHistory((items) => [...items.slice(-30), activePage.draft_layout]);
    setFuture((items) => items.slice(1));
    setActivePage({ ...activePage, draft_layout: next });
  }

  function updateSelected(update: Partial<WidgetNode>) {
    if (!activePage || !selectedId) return;
    const visit = (nodes: WidgetNode[]): WidgetNode[] =>
      nodes.map((node) => {
        if (node.id === selectedId) return { ...node, ...update };
        return node.children ? { ...node, children: visit(node.children) } : node;
      });
    commitLayout({ ...activePage.draft_layout, children: visit(activePage.draft_layout.children) });
  }

  function updateProp(key: string, value: unknown) {
    if (!selected) return;
    updateSelected({ props: { ...selected.props, [key]: value } });
  }

  function deleteSelected() {
    if (!activePage || !selectedId) return;
    const visit = (nodes: WidgetNode[]): WidgetNode[] =>
      nodes
        .filter((node) => node.id !== selectedId)
        .map((node) => node.children ? { ...node, children: visit(node.children) } : node);
    commitLayout({ ...activePage.draft_layout, children: visit(activePage.draft_layout.children) });
    setSelectedId(null);
  }

  function handleDrop(event: DragEvent<HTMLDivElement>) {
    event.preventDefault();
    if (!activePage) return;
    const type = event.dataTransfer.getData("application/x-nexora-widget");
    if (!type) return;
    const node = makeNode(type);
    commitLayout({
      ...activePage.draft_layout,
      children: [...activePage.draft_layout.children, node],
    });
    setSelectedId(node.id);
  }

  async function savePage() {
    if (!activePage) return;
    setMessage("Saving...");
    const response = await fetch(`/api/builder/pages/${activePage.id}`, {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        title: activePage.title,
        slug: activePage.slug,
        locale: activePage.locale,
        draft_layout: activePage.draft_layout,
        change_note: "Visual editor update",
      }),
    });
    if (!response.ok) {
      const result = (await response.json()) as { message?: string };
      setMessage(result.message ?? "Save failed.");
      return;
    }
    const result = (await response.json()) as { page: Page };
    setActivePage(result.page);
    setPages((items) => items.map((page) => page.id === result.page.id ? result.page : page));
    setMessage("Draft saved.");
  }

  async function publishPage() {
    if (!activePage) return;
    await savePage();
    const response = await fetch(`/api/builder/pages/${activePage.id}/publish`, { method: "POST" });
    if (response.ok) {
      const result = (await response.json()) as { page: Page };
      setActivePage(result.page);
      setMessage("Page published.");
    } else {
      setMessage("Publish failed.");
    }
  }

  useEffect(() => {
    if (!activePage || history.length === 0) return;
    if (saveTimer.current) clearTimeout(saveTimer.current);
    saveTimer.current = setTimeout(() => {
      void savePage();
    }, 2500);
    return () => {
      if (saveTimer.current) clearTimeout(saveTimer.current);
    };
  }, [activePage?.draft_layout]);

  async function createPage() {
    const response = await fetch("/api/builder/pages", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        title: "Untitled page",
        slug: `page-${Date.now().toString(36)}`,
        locale: "en",
        draft_layout: { version: 1, children: [] },
      }),
    });
    if (!response.ok) return;
    const result = (await response.json()) as { page: Page };
    setPages((items) => [result.page, ...items]);
    setActivePage(result.page);
    setSelectedId(null);
  }

  async function saveTheme() {
    const response = await fetch("/api/builder/theme", {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(theme),
    });
    setMessage(response.ok ? "Theme saved." : "Theme save failed.");
  }

  async function updateRegion(region: Region) {
    const response = await fetch(`/api/builder/regions/${region.id}`, {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ draft_layout: region.draft_layout, conditions: region.conditions }),
    });
    if (response.ok) setMessage("Region saved.");
  }

  async function publishRegion(region: Region) {
    await updateRegion(region);
    const response = await fetch(`/api/builder/regions/${region.id}/publish`, { method: "POST" });
    if (response.ok) {
      const result = (await response.json()) as { regions: Region[] };
      setRegions(result.regions);
      setMessage("Region published.");
    } else {
      setMessage("Region publish failed.");
    }
  }

  function setThemeValue(group: string, key: string, value: unknown) {
    setTheme((current) => ({
      ...current,
      [group]: { ...(typeof current[group] === "object" && current[group] ? current[group] as Record<string, unknown> : {}), [key]: value },
    }));
  }

  const canvasWidth = device === "desktop" ? "100%" : device === "tablet" ? "768px" : "375px";

  return (
    <main className="builder-shell">
      <header className="builder-topbar">
        <strong>Nexora Builder</strong>
        <div className="builder-actions">
          <button type="button" onClick={undo} disabled={!history.length}>Undo</button>
          <button type="button" onClick={redo} disabled={!future.length}>Redo</button>
          <button type="button" onClick={() => void savePage()}>Save</button>
          <button type="button" onClick={() => void publishPage()} className="primary">Publish</button>
        </div>
      </header>
      {message && <div className="builder-status" role="status">{message}</div>}

      <div className="builder-layout">
        <aside className="builder-sidebar">
          <nav className="builder-tabs" aria-label="Builder panels">
            {(["structure", "theme", "regions"] as const).map((tab) => (
              <button type="button" key={tab} onClick={() => setPanel(tab)} className={panel === tab ? "active" : ""}>
                {tab[0].toUpperCase() + tab.slice(1)}
              </button>
            ))}
          </nav>

          {panel === "structure" && (
            <>
              <div className="panel-heading">
                <h2>Pages</h2>
                <button type="button" onClick={() => void createPage()}>+</button>
              </div>
              <select
                value={activePage?.id ?? ""}
                onChange={(event) => {
                  const page = pages.find((item) => item.id === event.target.value);
                  if (page) setActivePage(page);
                  setSelectedId(null);
                }}
              >
                {pages.map((page) => <option key={page.id} value={page.id}>{page.title}</option>)}
              </select>
              {activePage && (
                <div className="page-fields">
                  <label>Title<input value={activePage.title} onChange={(event) => setActivePage({ ...activePage, title: event.target.value })} /></label>
                  <label>Slug<input value={activePage.slug} onChange={(event) => setActivePage({ ...activePage, slug: event.target.value })} /></label>
                </div>
              )}
              <h2>Widgets</h2>
              <div className="widget-palette">
                {(widgets.length ? widgets : Object.keys(defaultProps).map((key) => ({ id: null, widget_key: key, name: key, configuration_schema: {}, renderer: key, status: "active" }))).map((widget) => (
                  <button
                    type="button"
                    key={widget.widget_key}
                    draggable
                    onDragStart={(event: DragEvent<HTMLButtonElement>) => {
                      event.dataTransfer.setData("application/x-nexora-widget", widget.widget_key);
                    }}
                    onClick={() => {
                      if (!activePage) return;
                      const node = makeNode(widget.widget_key);
                      commitLayout({ ...activePage.draft_layout, children: [...activePage.draft_layout.children, node] });
                      setSelectedId(node.id);
                    }}
                  >
                    {widget.name}
                  </button>
                ))}
              </div>
            </>
          )}

          {panel === "theme" && (
            <>
              <h2>Global theme</h2>
              <label>Preset<input value={getText(theme.preset_name, "default")} onChange={(event) => setTheme((current) => ({ ...current, preset_name: event.target.value }))} /></label>
              {["primary", "secondary", "background", "text"].map((key) => (
                <label key={key}>{key}<input type="color" value={getText((theme.colors as Record<string, unknown> | undefined)?.[key], "#64748b")} onChange={(event) => setThemeValue("colors", key, event.target.value)} /></label>
              ))}
              <label>Font<input value={getText((theme.typography as Record<string, unknown> | undefined)?.fontFamily, "Inter, sans-serif")} onChange={(event) => setThemeValue("typography", "fontFamily", event.target.value)} /></label>
              <label>Custom CSS<textarea value={getText(theme.custom_css)} onChange={(event) => setTheme((current) => ({ ...current, custom_css: event.target.value }))} /></label>
              <button type="button" onClick={() => void saveTheme()}>Save theme</button>
            </>
          )}

          {panel === "regions" && (
            <>
              <h2>Header & footer</h2>
              {regions.map((region) => (
                <fieldset key={region.id}>
                  <legend>{region.region_type}: {region.name}</legend>
                  <label>Name<input value={region.name} onChange={(event) => setRegions((items) => items.map((item) => item.id === region.id ? { ...item, name: event.target.value } : item))} /></label>
                  <button type="button" onClick={() => void updateRegion(region)}>Save region</button>
                  <button type="button" onClick={() => void publishRegion(region)}>Publish region</button>
                </fieldset>
              ))}
              <button type="button" onClick={() => {
                void fetch("/api/builder/regions", {
                  method: "POST",
                  headers: { "Content-Type": "application/json" },
                  body: JSON.stringify({ region_type: "header", name: "Main header", draft_layout: { version: 1, children: [] } }),
                }).then((response) => response.json()).then((result: { region: Region }) => setRegions((items) => [...items, result.region]));
              }}>Add header</button>
              <button type="button" onClick={() => {
                void fetch("/api/builder/regions", {
                  method: "POST",
                  headers: { "Content-Type": "application/json" },
                  body: JSON.stringify({ region_type: "footer", name: "Main footer", draft_layout: { version: 1, children: [] } }),
                }).then((response) => response.json()).then((result: { region: Region }) => setRegions((items) => [...items, result.region]));
              }}>Add footer</button>
            </>
          )}
        </aside>

        <section className="builder-canvas-section">
          <div className="device-toolbar" role="toolbar" aria-label="Responsive preview">
            {(["desktop", "tablet", "mobile"] as const).map((size) => (
              <button type="button" key={size} className={device === size ? "active" : ""} onClick={() => setDevice(size)}>{size}</button>
            ))}
          </div>
          <div className="builder-canvas-scroll">
            {activePage ? (
              <div
                className="builder-canvas"
                style={{ width: canvasWidth, maxWidth: "100%", background: getText((theme.colors as Record<string, unknown> | undefined)?.background, "#ffffff") }}
                onDragOver={(event) => event.preventDefault()}
                onDragEnter={(event) => event.preventDefault()}
                onDrop={handleDrop}
              >
                {activePage.draft_layout.children.map((node) => (
                  <WidgetRenderer key={node.id} node={node} selected={selectedId === node.id} onSelect={() => setSelectedId(node.id)} />
                ))}
                {activePage.draft_layout.children.length === 0 && (
                  <div className="builder-empty">Drag a widget here or click one from the palette.</div>
                )}
              </div>
            ) : <p>Create a page to begin.</p>}
          </div>
        </section>

        <aside className="builder-inspector">
          <h2>Inspector</h2>
          {selected ? (
            <>
              <p><strong>{selected.type}</strong></p>
              {palettes[selected.type]?.map((key) => (
                <label key={key}>
                  {key === "binding" ? "Dynamic binding" : key}
                  {key === "align" ? (
                    <select value={getText(selected.props[key], "left")} onChange={(event) => updateProp(key, event.target.value)}>
                      <option>left</option><option>center</option><option>right</option>
                    </select>
                  ) : typeof selected.props[key] === "number" ? (
                    <input type="number" value={Number(selected.props[key])} onChange={(event) => updateProp(key, Number(event.target.value))} />
                  ) : (
                    <input value={getText(selected.props[key])} onChange={(event) => updateProp(key, event.target.value)} />
                  )}
                </label>
              ))}
              {selected.type === "section" && (
                <label>Background<input type="color" value={getText(selected.props.background, "#ffffff")} onChange={(event) => updateProp("background", event.target.value)} /></label>
              )}
              <label>Dynamic data binding<input value={getText(selected.props.binding)} placeholder="entry.title / product.price / tenant.name" onChange={(event) => updateProp("binding", event.target.value)} /></label>
              <button type="button" onClick={deleteSelected} className="danger">Delete widget</button>
            </>
          ) : <p>Select a widget to edit it.</p>}
        </aside>
      </div>

      <style jsx>{`
        .builder-shell { min-height: 100vh; background: #eef2f7; color: #111827; font-family: Inter, system-ui, sans-serif; }
        .builder-topbar { height: 56px; display: flex; align-items: center; justify-content: space-between; padding: 0 16px; background: #111827; color: white; }
        .builder-actions { display: flex; gap: 8px; }
        .builder-actions button, .builder-sidebar button, .builder-inspector button { border: 1px solid #cbd5e1; background: white; border-radius: 6px; padding: 7px 10px; cursor: pointer; }
        .builder-actions .primary { background: #2563eb; color: white; border-color: #2563eb; }
        .builder-status { position: fixed; z-index: 20; top: 68px; left: 50%; transform: translateX(-50%); background: #111827; color: white; border-radius: 999px; padding: 8px 14px; }
        .builder-layout { display: grid; grid-template-columns: 240px minmax(0, 1fr) 280px; height: calc(100vh - 56px); }
        .builder-sidebar, .builder-inspector { background: white; overflow-y: auto; border-right: 1px solid #dbe2ea; padding: 12px; }
        .builder-inspector { border-right: 0; border-left: 1px solid #dbe2ea; }
        .builder-tabs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px; margin-bottom: 12px; }
        .builder-tabs button.active { background: #1d4ed8; color: white; }
        .panel-heading { display: flex; justify-content: space-between; align-items: center; }
        .panel-heading h2 { margin: 0; }
        .builder-sidebar h2, .builder-inspector h2 { font-size: 14px; margin: 14px 0 8px; }
        .builder-sidebar label, .builder-inspector label { display: grid; gap: 5px; margin: 9px 0; font-size: 12px; }
        input, select, textarea { width: 100%; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 5px; padding: 7px; }
        textarea { min-height: 120px; font-family: monospace; }
        .widget-palette { display: grid; grid-template-columns: 1fr 1fr; gap: 7px; }
        .widget-palette button { min-height: 58px; }
        .builder-canvas-section { min-width: 0; overflow: hidden; }
        .device-toolbar { height: 48px; display: flex; justify-content: center; gap: 5px; align-items: center; border-bottom: 1px solid #dbe2ea; }
        .device-toolbar button.active { background: #1d4ed8; color: white; }
        .builder-canvas-scroll { height: calc(100% - 48px); overflow: auto; padding: 24px; box-sizing: border-box; }
        .builder-canvas { min-height: calc(100% - 48px); margin: 0 auto; border: 1px solid #cbd5e1; box-shadow: 0 12px 32px rgba(15,23,42,.12); transition: width .18s ease; }
        .builder-empty { min-height: 280px; display: grid; place-items: center; color: #64748b; border: 2px dashed #cbd5e1; margin: 16px; }
        fieldset { border: 1px solid #dbe2ea; border-radius: 8px; margin: 10px 0; }
        legend { font-size: 12px; }
        .danger { color: #b91c1c; margin-top: 12px; }
        @media (max-width: 1100px) { .builder-layout { grid-template-columns: 220px minmax(0,1fr) 240px; } }
        @media (max-width: 760px) { .builder-layout { grid-template-columns: 1fr; height: auto; } .builder-sidebar, .builder-inspector { max-height: none; } .builder-canvas-scroll { min-height: 500px; } }
      `}</style>
    </main>
  );
}

function WidgetRenderer({ node, selected, onSelect }: { node: WidgetNode; selected: boolean; onSelect: () => void }) {
  const props = node.props;
  const align = getText(props.align, "left");
  const binding = getText(props.binding);
  const style: CSSProperties = {
    border: selected ? "2px solid #2563eb" : "1px solid transparent",
    margin: "8px",
    padding: "8px",
    cursor: "pointer",
  };

  if (node.type === "heading") return <h2 style={{ ...style, textAlign: align as "left" | "center" | "right" }} onClick={onSelect}>{binding ? `{{${binding}}}` : getText(props.text, "Heading")}</h2>;
  if (node.type === "text") return <p style={{ ...style, textAlign: align as "left" | "center" | "right" }} onClick={onSelect}>{binding ? `{{${binding}}}` : getText(props.text, "Text")}</p>;
  if (node.type === "button") return <div style={{ ...style, textAlign: align as "left" | "center" | "right" }} onClick={onSelect}><button type="button">{binding ? `{{${binding}}}` : getText(props.text, "Button")}</button></div>;
  // Tenant-managed URLs are not a fixed Next.js image-domain allowlist.
  if (node.type === "image") return (
    <div style={style} onClick={onSelect}>
      {getText(props.src) ? (
        // eslint-disable-next-line @next/next/no-img-element
        <img src={getText(props.src)} alt={getText(props.alt)} style={{ maxWidth: "100%", height: "auto" }} />
      ) : <div style={{ height: 180, background: "#e2e8f0", display: "grid", placeItems: "center" }}>Image</div>}
    </div>
  );
  if (node.type === "spacer") return <div style={{ ...style, height: Number(props.height ?? 48) }} onClick={onSelect} />;
  if (node.type === "columns") return <div style={{ ...style, display: "grid", gridTemplateColumns: `repeat(${Math.max(1, Number(props.columnCount ?? 2))}, 1fr)`, gap: Number(props.gap ?? 24) }} onClick={onSelect}>{Array.from({ length: Math.max(1, Number(props.columnCount ?? 2)) }, (_, index) => <div key={index} style={{ minHeight: 100, border: "1px dashed #94a3b8" }}>Column {index + 1}</div>)}</div>;
  return <section style={{ ...style, background: getText(props.background, "#ffffff"), padding: Number(props.padding ?? 32) }} onClick={onSelect}><strong>Section</strong>{node.children?.map((child) => <WidgetRenderer key={child.id} node={child} selected={false} onSelect={() => undefined} />)}</section>;
}
