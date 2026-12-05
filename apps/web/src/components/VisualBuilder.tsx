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
  hero: ["title", "subtitle", "buttonText"],
  product_grid: ["title", "columnCount"],
  pricing: ["title", "price", "description"],
  testimonial: ["quote", "name", "role"],
  custom_html: ["html"],
};

const defaultProps: Record<string, Record<string, unknown>> = {
  heading: { text: "A beautiful heading", level: "h2", align: "left" },
  text: { text: "Add compelling content here.", align: "left" },
  button: { text: "Learn more", url: "#", variant: "primary", align: "left" },
  image: { src: "", alt: "Image description", width: 800, height: 450 },
  columns: { columnCount: 2, gap: 24 },
  spacer: { height: 48 },
  section: { background: "#ffffff", padding: 32, columns: 1 },
  hero: { title: "Make room for what matters.", subtitle: "Thoughtful essentials for everyday life.", buttonText: "Explore the collection" },
  product_grid: { title: "Bestsellers", columnCount: 3 },
  pricing: { title: "The complete set", price: "$48", description: "Everything you need, made to last." },
  testimonial: { quote: "The little details make all the difference. I use mine every day.", name: "Taylor Morgan", role: "Verified customer" },
  custom_html: { html: "<div>Your custom content</div>" },
};

const starterWidgets = [
  { widget_key: "hero", name: "Hero" },
  { widget_key: "heading", name: "Heading" },
  { widget_key: "product_grid", name: "Product Grid" },
  { widget_key: "pricing", name: "Pricing" },
  { widget_key: "testimonial", name: "Testimonial" },
  { widget_key: "custom_html", name: "Custom HTML" },
];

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
  const [offlinePreview, setOfflinePreview] = useState(false);
  const [history, setHistory] = useState<Layout[]>([]);
  const [future, setFuture] = useState<Layout[]>([]);
  const saveTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    const fetchBuilderData = async <T,>(path: string): Promise<T> => {
      const response = await fetch(path);
      if (!response.ok) {
        throw new Error(`Builder request failed (${response.status}).`);
      }
      return response.json() as Promise<T>;
    };

    void Promise.all([
      fetchBuilderData<{ widgets: Widget[] }>("/api/builder/widgets"),
      fetchBuilderData<{ pages: Page[] }>("/api/builder/pages"),
      fetchBuilderData<{ theme: Record<string, unknown> }>("/api/builder/theme"),
      fetchBuilderData<{ regions: Region[] }>("/api/builder/regions"),
    ]).then(([widgetData, pageData, themeData, regionData]) => {
      setWidgets(widgetData.widgets);
      setTheme(themeData.theme);
      setRegions(regionData.regions);
      setPages(pageData.pages);
      if (pageData.pages[0]) setActivePage(pageData.pages[0]);
    }).catch((error: unknown) => {
      const demoPage: Page = {
        id: "nexora-demo-home",
        slug: "home",
        locale: "en",
        title: "Home page",
        status: "draft",
        draft_layout: {
          version: 1,
          children: [makeNode("hero"), makeNode("product_grid")],
        },
        published_layout: null,
      };
      setOfflinePreview(true);
      setPages([demoPage]);
      setActivePage(demoPage);
      const reason = error instanceof Error ? error.message : "Builder API is unavailable.";
      setMessage(`${reason} Showing a local preview; changes are kept in this session.`);
    });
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
    if (offlinePreview) {
      setMessage("Preview changes applied.");
      return;
    }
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
    if (offlinePreview) {
      setMessage("Page published in preview.");
      return;
    }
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
    if (offlinePreview) {
      const page: Page = {
        id: crypto.randomUUID(),
        slug: `page-${Date.now().toString(36)}`,
        locale: "en",
        title: "Untitled page",
        status: "draft",
        draft_layout: { version: 1, children: [] },
        published_layout: null,
      };
      setPages((items) => [page, ...items]);
      setActivePage(page);
      setSelectedId(null);
      return;
    }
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
  const availableWidgets = [
    ...starterWidgets.map((widget) => ({ id: null, ...widget, configuration_schema: {}, renderer: widget.widget_key, status: "active" })),
    ...widgets.filter((widget) => !starterWidgets.some((starter) => starter.widget_key === widget.widget_key)),
  ];

  return (
    <main className="builder-shell">
      <header className="builder-topbar">
        <a className="builder-brand" href="/dashboard"><span className="builder-brand-mark">n</span><span>Nexora <i>/</i> Builder</span></a>
        <div className="builder-actions">
          <a className="builder-back" href="/dashboard">Dashboard</a>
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
                {availableWidgets.map((widget) => (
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
        .builder-shell { min-height: 100vh; background: #f3f4f9; color: #23243a; font-family: "DM Sans", Inter, system-ui, sans-serif; }
        .builder-topbar { height: 62px; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 0 18px; background: #fff; border-bottom: 1px solid #e6e7ef; }
        .builder-brand { display: flex; align-items: center; gap: 9px; font-size: 13px; font-weight: 700; text-decoration: none; color: #26253c; white-space: nowrap; }
        .builder-brand i { padding: 0 5px; color: #b6b5c5; font-style: normal; font-weight: 400; }
        .builder-brand-mark { width: 27px; height: 27px; display: grid; place-items: center; border-radius: 8px; background: #7658e8; color: white; font: 800 17px Manrope, sans-serif; }
        .builder-actions { display: flex; gap: 8px; }
        .builder-actions button, .builder-sidebar button, .builder-inspector button, .builder-back { border: 1px solid #e4e5ee; background: white; border-radius: 7px; padding: 8px 11px; cursor: pointer; font-size: 11px; font-weight: 600; color: #595a70; text-decoration: none; }
        .builder-actions button:disabled { opacity: .45; cursor: not-allowed; }
        .builder-actions .primary { background: #7658e8; color: white; border-color: #7658e8; }
        .builder-status { position: fixed; z-index: 20; top: 72px; left: 50%; transform: translateX(-50%); background: #25243b; color: white; border-radius: 999px; padding: 9px 15px; box-shadow: 0 6px 18px #25243b33; font-size: 12px; }
        .builder-layout { display: grid; grid-template-columns: 252px minmax(0, 1fr) 274px; height: calc(100vh - 62px); }
        .builder-sidebar, .builder-inspector { background: #fff; overflow-y: auto; border-right: 1px solid #e6e7ef; padding: 15px; }
        .builder-inspector { border-right: 0; border-left: 1px solid #e6e7ef; }
        .builder-tabs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px; margin-bottom: 18px; border-radius: 8px; background: #f5f5f9; padding: 4px; }
        .builder-tabs button { padding: 7px 4px; border: 0; background: transparent; color: #85869a; font-size: 10px; }
        .builder-tabs button.active { background: #fff; color: #7256dd; box-shadow: 0 1px 5px #24234214; }
        .panel-heading { display: flex; justify-content: space-between; align-items: center; }
        .panel-heading h2 { margin: 0; }
        .builder-sidebar h2, .builder-inspector h2 { color: #34354d; font: 700 12px Manrope, sans-serif; margin: 15px 0 9px; }
        .builder-sidebar label, .builder-inspector label { display: grid; gap: 6px; margin: 11px 0; color: #6f7085; font-size: 10px; font-weight: 600; }
        .builder-sidebar input, .builder-sidebar select, .builder-sidebar textarea, .builder-inspector input, .builder-inspector select { width: 100%; box-sizing: border-box; border: 1px solid #e4e5ee; border-radius: 7px; padding: 8px; color: #36374e; background: #fff; font-size: 11px; }
        .builder-sidebar textarea { min-height: 120px; font-family: monospace; }
        .widget-palette { display: grid; grid-template-columns: 1fr 1fr; gap: 7px; }
        .widget-palette button { min-height: 54px; display: grid; place-items: center; border-color: #e8e8f0; border-radius: 8px; color: #55566d; font-size: 10px; transition: border-color .15s, background .15s; }
        .widget-palette button:hover { border-color: #b8aafd; background: #fbfaff; color: #7256dd; }
        .builder-canvas-section { min-width: 0; overflow: hidden; background: #f3f4f9; }
        .device-toolbar { height: 49px; display: flex; justify-content: center; gap: 5px; align-items: center; border-bottom: 1px solid #e6e7ef; background: #fff; }
        .device-toolbar button { min-width: 73px; border: 0; border-radius: 6px; padding: 7px 10px; background: transparent; color: #85869a; cursor: pointer; font-size: 10px; text-transform: capitalize; }
        .device-toolbar button.active { background: #f0edff; color: #7256dd; font-weight: 700; }
        .builder-canvas-scroll { height: calc(100% - 49px); overflow: auto; padding: 24px; box-sizing: border-box; }
        .builder-canvas { min-height: calc(100% - 48px); margin: 0 auto; border: 1px solid #e1e2eb; border-radius: 3px; box-shadow: 0 14px 35px rgba(38,35,72,.12); transition: width .18s ease; }
        .builder-empty { min-height: 280px; display: grid; place-items: center; color: #85869a; border: 1px dashed #cbcbd9; border-radius: 8px; margin: 16px; font-size: 12px; }
        fieldset { border: 1px solid #e4e5ee; border-radius: 8px; margin: 10px 0; }
        legend { color: #77788d; font-size: 10px; }
        .danger { color: #b94a51 !important; margin-top: 12px; }
        @media (max-width: 1050px) { .builder-layout { grid-template-columns: 225px minmax(0,1fr) 230px; } }
        @media (max-width: 760px) { .builder-topbar { height: auto; min-height: 58px; padding: 9px 12px; flex-wrap: wrap; }.builder-actions { gap: 5px; }.builder-actions button, .builder-back { padding: 7px 8px; font-size: 10px; }.builder-layout { grid-template-columns: 1fr; height: auto; }.builder-sidebar { max-height: none; }.builder-inspector { max-height: 320px; border-top: 1px solid #e6e7ef; border-left: 0; }.builder-canvas-section { min-height: 510px; }.builder-canvas-scroll { min-height: 460px; padding: 15px; } }
        @media (max-width: 420px) { .builder-brand > span:last-child { display: none; }.builder-actions { width: 100%; justify-content: space-between; }.builder-back { margin-right: auto; }.device-toolbar button { min-width: 65px; } }
      `}</style>
    </main>
  );
}

function WidgetRenderer({ node, selected, onSelect }: { node: WidgetNode; selected: boolean; onSelect: () => void }) {
  const props = node.props;
  const align = getText(props.align, "left");
  const binding = getText(props.binding);
  const style: CSSProperties = {
    border: selected ? "2px solid #8065e9" : "1px solid transparent",
    borderRadius: "8px",
    margin: "8px",
    padding: "10px",
    cursor: "pointer",
  };

  if (node.type === "hero") return (
    <section style={{ ...style, minHeight: 240, display: "grid", alignContent: "center", justifyItems: "start", gap: 12, padding: 32, color: "#29233d", background: "linear-gradient(120deg, #f3efff, #f9f6f0)" }} onClick={onSelect}>
      <span style={{ color: "#7658e8", fontSize: 10, fontWeight: 700, letterSpacing: 1.2 }}>MADE FOR YOUR EVERYDAY</span>
      <strong style={{ maxWidth: 420, fontSize: 30, lineHeight: 1.15 }}>{getText(props.title, "A beautiful new collection")}</strong>
      <span style={{ color: "#777487", fontSize: 13 }}>{getText(props.subtitle, "Thoughtful details. Made to last.")}</span>
      <button type="button" style={{ border: 0, borderRadius: 6, padding: "10px 14px", background: "#7658e8", color: "white" }}>{getText(props.buttonText, "Shop the collection")}</button>
    </section>
  );
  if (node.type === "product_grid") return (
    <section style={{ ...style, padding: 18 }} onClick={onSelect}>
      <h2 style={{ margin: "0 0 14px", fontSize: 20 }}>{getText(props.title, "Bestsellers")}</h2>
      <div style={{ display: "grid", gridTemplateColumns: `repeat(${Math.max(1, Number(props.columnCount ?? 3))}, minmax(0, 1fr))`, gap: 12 }}>
        {["Everyday Tote", "Studio Bottle", "Weekend Bundle"].map((item, index) => <div key={item}><div style={{ aspectRatio: "1 / .86", display: "grid", placeItems: "center", borderRadius: 7, background: ["#eee8df", "#e7edf1", "#efe8e4"][index], color: "#8b8178", fontSize: 24 }}>◇</div><strong style={{ display: "block", marginTop: 8, fontSize: 12 }}>{item}</strong><span style={{ color: "#777", fontSize: 11 }}>${[64, 26, 118][index]}.00</span></div>)}
      </div>
    </section>
  );
  if (node.type === "pricing") return <section style={{ ...style, maxWidth: 340, margin: "24px auto", padding: 24, textAlign: "center", borderColor: "#e8e5f1", boxShadow: "0 10px 30px #342b5110" }} onClick={onSelect}><h3>{getText(props.title, "The complete set")}</h3><strong style={{ display: "block", margin: "12px 0", color: "#7658e8", fontSize: 30 }}>{getText(props.price, "$48")}</strong><p style={{ color: "#777", fontSize: 12 }}>{getText(props.description, "Everything you need, made to last.")}</p><button type="button">Choose this plan</button></section>;
  if (node.type === "testimonial") return <blockquote style={{ ...style, maxWidth: 540, margin: "20px auto", padding: 24, background: "#faf9ff", textAlign: "center" }} onClick={onSelect}><span style={{ color: "#9b84ef", fontSize: 25 }}>“</span><p style={{ fontSize: 16, lineHeight: 1.6 }}>{getText(props.quote, "The little details make all the difference.")}</p><strong style={{ fontSize: 12 }}>{getText(props.name, "Taylor Morgan")}</strong><footer style={{ marginTop: 4, color: "#777", fontSize: 10 }}>{getText(props.role, "Verified customer")}</footer></blockquote>;
  if (node.type === "custom_html") return <pre style={{ ...style, overflow: "auto", padding: 14, color: "#53546a", background: "#f7f7fa", fontSize: 11, whiteSpace: "pre-wrap" }} onClick={onSelect}>{getText(props.html, "<div>Your custom content</div>")}</pre>;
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
