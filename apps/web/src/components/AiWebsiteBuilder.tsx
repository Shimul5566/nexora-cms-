"use client";

import { useEffect, useState, type FormEvent } from "react";

type WidgetNode = {
  id: string;
  type: string;
  props: Record<string, unknown>;
  children?: WidgetNode[];
};

type Layout = { version: number; children: WidgetNode[] };
type Generation = {
  id: string;
  prompt: string;
  layout: Layout;
  explanation: Record<string, unknown>;
  version_number: number;
  status: string;
  created_at: string;
};

export default function AiWebsiteBuilder() {
  const [prompt, setPrompt] = useState("");
  const [style, setStyle] = useState("modern");
  const [device, setDevice] = useState<"desktop" | "tablet" | "mobile">("desktop");
  const [generation, setGeneration] = useState<Generation | null>(null);
  const [history, setHistory] = useState<Generation[]>([]);
  const [message, setMessage] = useState("");
  const [iteration, setIteration] = useState("");
  const [title, setTitle] = useState("AI generated page");
  const [slug, setSlug] = useState("ai-generated-page");

  useEffect(() => { void loadHistory(); }, []);

  async function loadHistory() {
    const response = await fetch("/api/ai-builder/history");
    if (!response.ok) return;
    const result = (await response.json()) as { data?: Generation[] };
    setHistory(result.data ?? []);
  }

  async function generate(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setMessage("Generating layout...");
    const response = await fetch("/api/ai-builder/generate", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ prompt, style, device }),
    });
    const result = (await response.json()) as {
      generation?: Generation;
      message?: string;
    };
    if (!response.ok) {
      setMessage(result.message ?? "Generation failed.");
      return;
    }
    setGeneration(result.generation ?? null);
    setMessage("Layout generated.");
    await loadHistory();
  }

  async function iterate(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!generation) return;
    setMessage("Applying prompt iteration...");
    const response = await fetch(`/api/ai-builder/generations/${generation.id}/iterate`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ prompt: iteration }),
    });
    const result = (await response.json()) as { generation?: Generation; message?: string };
    if (!response.ok) {
      setMessage(result.message ?? "Iteration failed.");
      return;
    }
    setGeneration(result.generation ?? null);
    setIteration("");
    setMessage("New version created.");
    await loadHistory();
  }

  async function applyGeneration() {
    if (!generation) return;
    const response = await fetch(`/api/ai-builder/generations/${generation.id}/apply`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ title, slug, locale: "en" }),
    });
    const result = (await response.json()) as { applied?: boolean; page_id?: string; message?: string };
    setMessage(response.ok ? `Applied to page ${result.page_id ?? ""}.` : result.message ?? "Apply failed.");
  }

  const canvasWidth = device === "desktop" ? "100%" : device === "tablet" ? "768px" : "375px";

  return (
    <main className="ai-builder">
      <header>
        <div><h1>AI Website Builder</h1><p>Natural-language layouts compatible with the visual page builder</p></div>
        {message && <p role="status">{message}</p>}
      </header>
      <div className="builder-grid">
        <aside className="prompt-panel">
          <form onSubmit={generate}>
            <label>Describe the website
              <textarea value={prompt} onChange={(event) => setPrompt(event.target.value)} required minLength={10} maxLength={10000} placeholder="Create a modern landing page for a sustainable furniture store with a hero, features, CTA, and image section." />
            </label>
            <label>Style
              <select value={style} onChange={(event) => setStyle(event.target.value)}>
                <option value="modern">Modern</option>
                <option value="bold">Bold</option>
                <option value="minimal">Minimal</option>
                <option value="editorial">Editorial</option>
              </select>
            </label>
            <label>Device
              <select value={device} onChange={(event) => setDevice(event.target.value as "desktop" | "tablet" | "mobile")}>
                <option value="desktop">Desktop</option><option value="tablet">Tablet</option><option value="mobile">Mobile</option>
              </select>
            </label>
            <button type="submit" disabled={prompt.trim().length < 10}>Generate website layout</button>
          </form>

          {generation && (
            <form onSubmit={iterate} className="iterate">
              <h2>Iterate version {generation.version_number}</h2>
              <textarea value={iteration} onChange={(event) => setIteration(event.target.value)} required minLength={3} maxLength={10000} placeholder="Make the hero dark, center all text, and add more spacing." />
              <button type="submit">Generate next version</button>
            </form>
          )}

          <section className="history">
            <h2>Prompt history</h2>
            {history.map((item) => (
              <button type="button" key={item.id} onClick={() => setGeneration(item)}>
                <strong>v{item.version_number}</strong>
                <span>{item.prompt.slice(0, 90)}{item.prompt.length > 90 ? "…" : ""}</span>
              </button>
            ))}
          </section>
        </aside>

        <section className="preview-column">
          <div className="preview-toolbar">
            <strong>{device} preview</strong>
            {generation && <span>{generation.explanation.summary as string}</span>}
          </div>
          <div className="preview-scroll">
            <div className="preview-canvas" style={{ width: canvasWidth, maxWidth: "100%" }}>
              {generation ? <LayoutPreview layout={generation.layout} /> : (
                <div className="empty">Describe a website to generate a structured builder layout.</div>
              )}
            </div>
          </div>
        </section>

        <aside className="apply-panel">
          <h2>Apply to builder</h2>
          <label>Page title<input value={title} onChange={(event) => setTitle(event.target.value)} /></label>
          <label>Slug<input value={slug} onChange={(event) => setSlug(event.target.value)} pattern="[a-z0-9]+(-[a-z0-9]+)*" /></label>
          <button type="button" onClick={() => void applyGeneration()} disabled={!generation}>Create/apply page</button>
          {generation && (
            <details>
              <summary>Structured layout JSON</summary>
              <pre>{JSON.stringify(generation.layout, null, 2)}</pre>
            </details>
          )}
        </aside>
      </div>

      <style jsx>{`
        .ai-builder { min-height:100vh; background:#eef2f7; font-family:Inter,system-ui,sans-serif; }
        header { height:64px; background:#111827; color:white; display:flex; align-items:center; justify-content:space-between; padding:0 18px; }
        header h1,header p { margin:4px 0; }
        .builder-grid { display:grid; grid-template-columns:280px minmax(0,1fr) 260px; height:calc(100vh - 64px); }
        .prompt-panel,.apply-panel { background:white; padding:14px; overflow:auto; border-right:1px solid #dbe2ea; }
        .apply-panel { border-right:0; border-left:1px solid #dbe2ea; }
        .prompt-panel form,.iterate,.apply-panel { display:grid; gap:10px; }
        label { display:grid; gap:5px; font-size:13px; }
        textarea,input,select,button { box-sizing:border-box; padding:8px; }
        textarea { min-height:120px; }
        .history { margin-top:16px; display:grid; gap:6px; }
        .history button { display:grid; text-align:left; }
        .preview-column { min-width:0; overflow:hidden; }
        .preview-toolbar { height:48px; display:flex; align-items:center; justify-content:space-between; padding:0 14px; border-bottom:1px solid #dbe2ea; background:white; }
        .preview-scroll { height:calc(100% - 48px); overflow:auto; padding:24px; }
        .preview-canvas { min-height:600px; margin:0 auto; background:white; box-shadow:0 12px 32px rgba(15,23,42,.12); border:1px solid #cbd5e1; transition:width .2s ease; }
        .empty { min-height:600px; display:grid; place-items:center; color:#64748b; border:2px dashed #cbd5e1; margin:16px; }
        details pre { max-height:240px; overflow:auto; background:#0f172a; color:#e2e8f0; padding:10px; }
        @media(max-width:1000px){ .builder-grid{grid-template-columns:220px minmax(0,1fr)}.apply-panel{display:none} }
        @media(max-width:760px){ .builder-grid{grid-template-columns:1fr;height:auto}.prompt-panel,.preview-column,.apply-panel{min-height:420px}.preview-scroll{height:500px} }
      `}</style>
    </main>
  );
}

function LayoutPreview({ layout }: { layout: Layout }) {
  const walk = (nodes: WidgetNode[]) => nodes.map((node) => (
    <WidgetPreview key={node.id} node={node} />
  ));
  return <div>{walk(layout.children)}</div>;
}

function WidgetPreview({ node }: { node: WidgetNode }) {
  const props = node.props;
  const align = typeof props.align === "string" ? props.align : "left";
  if (node.type === "heading") return <h2 style={{ textAlign: align as "left" | "center" | "right", margin: 16 }}>{String(props.text ?? "Heading")}</h2>;
  if (node.type === "text") return <p style={{ textAlign: align as "left" | "center" | "right", margin: "16px" }}>{String(props.text ?? "")}</p>;
  if (node.type === "button") return <div style={{ textAlign: align as "left" | "center" | "right", padding: 16 }}><button type="button">{String(props.text ?? "Button")}</button></div>;
  if (node.type === "image") return <div style={{ margin: 16, minHeight: 180, background: "#e2e8f0", display: "grid", placeItems: "center" }}>Image widget</div>;
  if (node.type === "spacer") return <div style={{ height: Number(props.height ?? 48) }} />;
  if (node.type === "columns") return <div style={{ display: "grid", gridTemplateColumns: `repeat(${Number(props.columnCount ?? 2)},1fr)`, gap: Number(props.gap ?? 24), margin: 16 }}>{Array.from({ length: Number(props.columnCount ?? 2) }, (_, index) => <div key={index} style={{ minHeight: 100, border: "1px dashed #94a3b8" }} />)}</div>;
  return (
    <section style={{ background: String(props.background ?? "#ffffff"), padding: Number(props.padding ?? 32), margin: 8 }}>
      {node.children ? <LayoutPreview layout={{ version: 1, children: node.children }} /> : <strong>Section</strong>}
    </section>
  );
}
