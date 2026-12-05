"use client";

import { useEffect, useState, type FormEvent } from "react";

type Overview = {
  audit: null | { id: string; score: number; status: string; target_url: string | null; created_at: string };
  issues: Array<{ id: string; severity: string; code: string; title: string; message: string; recommendation: string }>;
  seo_metadata_count: number;
  geo_profile_count: number;
  llmo_profile_count: number;
  question_count: number;
  chunk_count: number;
  redirect_count: number;
};

type RedirectRow = {
  id: string;
  source_path: string;
  destination: string;
  status_code: number;
  active: boolean;
};

type Geo = {
  profiles: Array<{ id: string; name: string; country_code: string | null; locale: string | null; active: boolean }>;
  entities: Array<{ id: string; canonical_name: string; primary_topic: string | null; authority_score: number | null }>;
  questions: Array<{ id: string; topic: string; question: string; intent: string; answer_status: string; authority_score: number | null }>;
  rules: Array<{ id: string; entity_type: string; entity_id: string; priority: number; active: boolean }>;
};

type Llmo = {
  profiles: Array<{ id: string; entity_type: string; entity_id: string; locale: string; answer_summary: string | null }>;
  chunks: Array<{ id: string; entity_type: string; entity_id: string; locale: string; heading: string | null; summary: string | null; content: string }>;
  snapshots: Array<{ id: string; provider: string; subject: string; visibility_score: number | null; citations: number; measured_at: string }>;
};

export default function SeoAdmin() {
  const [tab, setTab] = useState<"overview" | "metadata" | "audit" | "redirects" | "geo" | "llmo" | "assistant">("overview");
  const [overview, setOverview] = useState<Overview | null>(null);
  const [redirects, setRedirects] = useState<RedirectRow[]>([]);
  const [geo, setGeo] = useState<Geo | null>(null);
  const [llmo, setLlmo] = useState<Llmo | null>(null);
  const [message, setMessage] = useState("");
  const [assistantAnswer, setAssistantAnswer] = useState("");
  const [assistantCitations, setAssistantCitations] = useState<Array<{ type: string; id: string; scope: string }>>([]);

  useEffect(() => {
    void loadAll();
  }, []);

  async function loadAll() {
    const [overviewResponse, redirectResponse, geoResponse, llmoResponse] = await Promise.all([
      fetch("/api/seo/overview"),
      fetch("/api/seo/redirects"),
      fetch("/api/seo/geo"),
      fetch("/api/seo/llmo"),
    ]);
    if (overviewResponse.ok) setOverview((await overviewResponse.json()) as Overview);
    if (redirectResponse.ok) setRedirects(((await redirectResponse.json()) as { redirects: RedirectRow[] }).redirects);
    if (geoResponse.ok) setGeo((await geoResponse.json()) as Geo);
    if (llmoResponse.ok) setLlmo((await llmoResponse.json()) as Llmo);
  }

  async function saveMetadata(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/seo/metadata", {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        entity_type: form.get("entity_type"),
        entity_id: form.get("entity_id"),
        locale: form.get("locale"),
        title: form.get("title"),
        description: form.get("description"),
        canonical_url: form.get("canonical_url"),
        robots_directives: String(form.get("robots") ?? "").split(",").map((value) => value.trim()).filter(Boolean),
        open_graph: { title: form.get("title"), description: form.get("description"), image: form.get("og_image") },
        social_metadata: { twitter_card: form.get("twitter_card") },
        focus_terms: String(form.get("focus_terms") ?? "").split(",").map((value) => value.trim()).filter(Boolean),
      }),
    });
    const result = (await response.json()) as { message?: string };
    setMessage(response.ok ? "SEO metadata saved." : result.message ?? "Metadata save failed.");
  }

  async function runAudit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const payload: Record<string, string | number> = Object.fromEntries(
      Array.from(form.entries()).map(([key, value]) => [key, String(value)])
    );
    payload.h1_count = Number(payload.h1_count ?? 1);
    payload.image_count = Number(payload.image_count ?? 0);
    payload.image_missing_alt_count = Number(payload.image_missing_alt_count ?? 0);
    payload.status_code = Number(payload.status_code ?? 200);
    payload.word_count = Number(payload.word_count ?? 0);
    const response = await fetch("/api/seo/audit", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
    });
    setMessage(response.ok ? "Technical SEO audit completed." : "Audit failed.");
    if (response.ok) await loadAll();
  }

  async function createRedirect(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/seo/redirects", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        source_path: form.get("source_path"),
        destination: form.get("destination"),
        status_code: Number(form.get("status_code")),
        active: true,
      }),
    });
    setMessage(response.ok ? "Redirect saved." : "Redirect save failed.");
    if (response.ok) await loadAll();
  }

  async function deleteRedirect(id: string) {
    const response = await fetch(`/api/seo/redirects/${id}`, { method: "DELETE" });
    if (response.ok) await loadAll();
  }

  async function saveGeoProfile(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/seo/geo/profiles", {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        name: form.get("name"),
        country_code: String(form.get("country_code") ?? "").toUpperCase() || null,
        region_code: form.get("region_code") || null,
        locale: form.get("locale") || null,
        currency: String(form.get("currency") ?? "").toUpperCase() || null,
        timezone: form.get("timezone") || null,
        settings: {},
        active: true,
      }),
    });
    setMessage(response.ok ? "GEO profile saved." : "GEO profile save failed.");
    if (response.ok) await loadAll();
  }

  async function saveQuestion(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/seo/geo/questions", {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        topic: form.get("topic"),
        question: form.get("question"),
        intent: form.get("intent"),
        answer_status: "missing",
        recommended_heading: form.get("recommended_heading") || null,
      }),
    });
    setMessage(response.ok ? "Question analysis saved." : "Question save failed.");
    if (response.ok) await loadAll();
  }

  async function saveLlmoProfile(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/seo/llmo/profiles", {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        entity_type: form.get("entity_type"),
        entity_id: form.get("entity_id"),
        locale: form.get("locale"),
        answer_summary: form.get("answer_summary"),
        key_facts: String(form.get("key_facts") ?? "").split("\n").map((value) => value.trim()).filter(Boolean),
        citation_urls: String(form.get("citation_urls") ?? "").split("\n").map((value) => value.trim()).filter(Boolean),
        entity_relationships: [],
        ai_crawl_policy: { allow: true, published_only: true },
      }),
    });
    setMessage(response.ok ? "LLMO profile saved." : "LLMO profile save failed.");
    if (response.ok) await loadAll();
  }

  async function generateChunks(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/seo/llmo/chunks", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        entity_type: form.get("chunk_entity_type"),
        entity_id: form.get("chunk_entity_id"),
        locale: form.get("chunk_locale"),
        heading: form.get("chunk_heading"),
        content: form.get("chunk_content"),
        questions: String(form.get("chunk_questions") ?? "").split("\n").map((value) => value.trim()).filter(Boolean),
      }),
    });
    setMessage(response.ok ? "Semantic chunks regenerated." : "Semantic chunking failed.");
    if (response.ok) await loadAll();
  }

  async function askAssistant(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/seo/assistant", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        purpose: form.get("purpose"),
        question: form.get("question"),
        entity_type: form.get("entity_type") || null,
        entity_id: form.get("entity_id") || null,
      }),
    });
    const result = (await response.json()) as {
      answer?: string;
      citations?: Array<{ type: string; id: string; scope: string }>;
      message?: string;
    };
    setAssistantAnswer(result.answer ?? result.message ?? "");
    setAssistantCitations(result.citations ?? []);
  }

  return (
    <main className="seo-admin">
      <header>
        <div><h1>SEO · GEO · LLMO · AIO</h1><p>Search and AI optimization workspace</p></div>
        {message && <p role="status">{message}</p>}
      </header>
      <nav className="tabs" aria-label="Optimization sections">
        {(["overview", "metadata", "audit", "redirects", "geo", "llmo", "assistant"] as const).map((item) => (
          <button type="button" key={item} className={tab === item ? "active" : ""} onClick={() => setTab(item)}>
            {item === "llmo" ? "LLMO" : item === "geo" ? "GEO" : item === "assistant" ? "AIO Assistant" : item[0].toUpperCase() + item.slice(1)}
          </button>
        ))}
      </nav>

      {tab === "overview" && (
        <section>
          <div className="metrics">
            <article><strong>{overview?.audit?.score ?? "—"}</strong><span>Latest audit score</span></article>
            <article><strong>{overview?.seo_metadata_count ?? 0}</strong><span>Metadata records</span></article>
            <article><strong>{overview?.geo_profile_count ?? 0}</strong><span>GEO profiles</span></article>
            <article><strong>{overview?.llmo_profile_count ?? 0}</strong><span>LLMO profiles</span></article>
            <article><strong>{overview?.question_count ?? 0}</strong><span>Questions</span></article>
            <article><strong>{overview?.chunk_count ?? 0}</strong><span>Semantic chunks</span></article>
            <article><strong>{overview?.redirect_count ?? 0}</strong><span>Active redirects</span></article>
          </div>
          {overview?.issues?.map((issue) => (
            <article className={`issue ${issue.severity}`} key={issue.id}>
              <strong>{issue.title}</strong>
              <p>{issue.message}</p>
              <small>{issue.recommendation}</small>
            </article>
          ))}
        </section>
      )}

      {tab === "metadata" && (
        <section>
          <h2>Dynamic metadata</h2>
          <form onSubmit={saveMetadata} className="grid-form">
            <label>Entity type<input name="entity_type" required placeholder="page, entry, product" /></label>
            <label>Entity ID<input name="entity_id" required pattern="[0-9a-fA-F-]{36}" /></label>
            <label>Locale<input name="locale" defaultValue="en" /></label>
            <label>Title<input name="title" maxLength={300} /></label>
            <label>Description<textarea name="description" maxLength={500} /></label>
            <label>Canonical URL<input name="canonical_url" type="url" /></label>
            <label>Robots<input name="robots" placeholder="index, follow" /></label>
            <label>OG image<input name="og_image" type="url" /></label>
            <label>Twitter card<select name="twitter_card"><option>summary_large_image</option><option>summary</option></select></label>
            <label className="wide">Focus terms<input name="focus_terms" placeholder="cms, seo, llm" /></label>
            <button type="submit">Save metadata</button>
          </form>
        </section>
      )}

      {tab === "audit" && (
        <section>
          <h2>Technical SEO audit</h2>
          <form onSubmit={runAudit} className="grid-form">
            <label>Target type<input name="target_type" required placeholder="page / entry / product" /></label>
            <label>Target ID<input name="target_id" pattern="[0-9a-fA-F-]{36}" /></label>
            <label>Target URL<input name="target_url" type="url" /></label>
            <label>Title<input name="title" /></label>
            <label>Description<textarea name="description" /></label>
            <label>Canonical URL<input name="canonical_url" type="url" /></label>
            <label>H1 count<input name="h1_count" type="number" min={0} defaultValue={1} /></label>
            <label>Images missing alt<input name="image_missing_alt_count" type="number" min={0} defaultValue={0} /></label>
            <label>HTTP status<input name="status_code" type="number" min={100} max={599} defaultValue={200} /></label>
            <label>Word count<input name="word_count" type="number" min={0} defaultValue={300} /></label>
            <label>Robots<input name="robots" placeholder="index, follow" /></label>
            <button type="submit">Run audit</button>
          </form>
        </section>
      )}

      {tab === "redirects" && (
        <section>
          <h2>Redirect manager</h2>
          <form onSubmit={createRedirect} className="grid-form">
            <label>Source path<input name="source_path" required pattern="/.*" placeholder="/old-page" /></label>
            <label>Destination URL<input name="destination" type="url" required placeholder="https://example.com/new-page" /></label>
            <label>Status<select name="status_code"><option value="301">301 Permanent</option><option value="302">302 Temporary</option><option value="307">307 Temporary</option><option value="308">308 Permanent</option></select></label>
            <button type="submit">Create redirect</button>
          </form>
          <ul>{redirects.map((redirect) => (
            <li key={redirect.id}><strong>{redirect.source_path}</strong> → {redirect.destination} ({redirect.status_code}) <button type="button" onClick={() => void deleteRedirect(redirect.id)}>Disable</button></li>
          ))}</ul>
        </section>
      )}

      {tab === "geo" && (
        <section>
          <h2>GEO entity authority & question analysis</h2>
          <form onSubmit={saveGeoProfile} className="grid-form">
            <label>Profile name<input name="name" required /></label>
            <label>Country code<input name="country_code" maxLength={2} pattern="[A-Za-z]{2}" /></label>
            <label>Region<input name="region_code" /></label>
            <label>Locale<input name="locale" defaultValue="en" /></label>
            <label>Currency<input name="currency" maxLength={3} /></label>
            <label>Timezone<input name="timezone" placeholder="America/New_York" /></label>
            <button type="submit">Save GEO profile</button>
          </form>
          <form onSubmit={saveQuestion} className="grid-form">
            <label>Topic<input name="topic" required /></label>
            <label>Question<textarea name="question" required /></label>
            <label>Intent<select name="intent"><option>informational</option><option>navigational</option><option>commercial</option><option>transactional</option><option>local</option></select></label>
            <label>Recommended heading<input name="recommended_heading" /></label>
            <button type="submit">Save question</button>
          </form>
          <ul>{geo?.questions.map((question) => <li key={question.id}><strong>{question.topic}</strong>: {question.question} ({question.intent}, {question.answer_status})</li>)}</ul>
        </section>
      )}

      {tab === "llmo" && (
        <section>
          <h2>LLMO semantic indexing</h2>
          <form onSubmit={saveLlmoProfile} className="grid-form">
            <label>Entity type<input name="entity_type" required placeholder="entry, product, page" /></label>
            <label>Entity ID<input name="entity_id" required pattern="[0-9a-fA-F-]{36}" /></label>
            <label>Locale<input name="locale" defaultValue="en" /></label>
            <label className="wide">Answer summary<textarea name="answer_summary" /></label>
            <label className="wide">Key facts, one per line<textarea name="key_facts" /></label>
            <label className="wide">Citation URLs, one per line<textarea name="citation_urls" /></label>
            <button type="submit">Save LLMO profile</button>
          </form>
          <form onSubmit={generateChunks} className="grid-form">
            <label>Entity type<input name="chunk_entity_type" required /></label>
            <label>Entity ID<input name="chunk_entity_id" required pattern="[0-9a-fA-F-]{36}" /></label>
            <label>Locale<input name="chunk_locale" defaultValue="en" /></label>
            <label>Heading<input name="chunk_heading" /></label>
            <label className="wide">Published content<textarea name="chunk_content" required /></label>
            <label className="wide">Questions, one per line<textarea name="chunk_questions" /></label>
            <button type="submit">Generate semantic chunks</button>
          </form>
          <p>{llmo?.chunks.length ?? 0} semantic chunks · {llmo?.snapshots.length ?? 0} visibility snapshots</p>
        </section>
      )}

      {tab === "assistant" && (
        <section>
          <h2>AIO assistant</h2>
          <form onSubmit={askAssistant} className="grid-form">
            <label>Purpose<select name="purpose"><option>seo_assistant</option><option>geo_assistant</option><option>llmo_assistant</option><option>content_assistant</option></select></label>
            <label>Question<textarea name="question" required /></label>
            <label>Entity type<input name="entity_type" /></label>
            <label>Entity ID<input name="entity_id" pattern="[0-9a-fA-F-]{36}" /></label>
            <button type="submit">Ask assistant</button>
          </form>
          {assistantAnswer && <article className="answer"><h3>Answer</h3><p>{assistantAnswer}</p>{assistantCitations.length > 0 && <ul>{assistantCitations.map((citation) => <li key={`${citation.type}-${citation.id}`}>{citation.type}: {citation.id}</li>)}</ul>}</article>}
        </section>
      )}

      <footer className="discovery-links">
        <a href="/api/seo/sitemap.xml" target="_blank" rel="noreferrer">Sitemap</a>
        <a href="/api/seo/robots.txt" target="_blank" rel="noreferrer">robots.txt</a>
        <a href="/api/seo/llms.txt" target="_blank" rel="noreferrer">llms.txt</a>
      </footer>

      <style jsx>{`
        .seo-admin { max-width:1180px; margin:0 auto; padding:24px; font-family:Inter,system-ui,sans-serif; }
        header { display:flex; justify-content:space-between; align-items:center; }
        .tabs { display:flex; flex-wrap:wrap; gap:6px; margin:16px 0; }
        .tabs button.active { background:#1d4ed8; color:white; }
        .metrics { display:grid; grid-template-columns:repeat(auto-fit,minmax(140px,1fr)); gap:10px; }
        .metrics article { border:1px solid #dbe2ea; border-radius:10px; padding:12px; display:grid; }
        .metrics strong { font-size:28px; }
        .issue { border-left:4px solid #94a3b8; padding:10px 12px; margin:8px 0; }
        .issue.high,.issue.critical { border-color:#dc2626 }.issue.medium{border-color:#d97706}
        .grid-form { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; }
        .grid-form label { display:grid; gap:5px; }
        .wide { grid-column:1/-1; }
        input,textarea,select,button { box-sizing:border-box; padding:8px; }
        textarea { min-height:90px; }
        .discovery-links { display:flex; gap:16px; margin-top:24px; border-top:1px solid #dbe2ea; padding-top:16px; }
        .answer { border:1px solid #dbe2ea; border-radius:10px; padding:16px; }
        @media(max-width:760px){ .grid-form{grid-template-columns:1fr}.wide{grid-column:auto}.tabs{display:grid;grid-template-columns:repeat(2,1fr)} }
      `}</style>
    </main>
  );
}
