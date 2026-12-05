/* eslint-disable @next/next/no-img-element */
"use client";

import { useEffect, useState, type FormEvent } from "react";

type Asset = {
  id: string;
  filename: string;
  original_filename: string;
  mime_type: string;
  byte_size: number;
  width: number | null;
  height: number | null;
  public_url: string | null;
  alt_text: string | null;
  caption: string | null;
  status: string;
  derivatives?: Array<{ id: string; derivative_type: string; width: number | null; mime_type: string; public_url: string }>;
};

export default function MediaManager() {
  const [assets, setAssets] = useState<Asset[]>([]);
  const [selected, setSelected] = useState<Asset | null>(null);
  const [query, setQuery] = useState("");
  const [message, setMessage] = useState("");

  useEffect(() => {
    void loadAssets();
  }, []);

  async function loadAssets(search = "") {
    const params = new URLSearchParams();
    if (search) params.set("q", search);
    const response = await fetch(`/api/media?${params.toString()}`);
    if (!response.ok) return;
    const result = (await response.json()) as { data?: Asset[]; assets?: Asset[] };
    setAssets(result.data ?? result.assets ?? []);
  }

  async function upload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/media", {
      method: "POST",
      body: form,
    });
    const result = (await response.json()) as { asset?: Asset; message?: string };
    if (!response.ok) {
      setMessage(result.message ?? "Upload failed.");
      return;
    }
    setMessage("Media uploaded and image derivatives queued/generated.");
    event.currentTarget.reset();
    await loadAssets(query);
  }

  async function updateAsset(asset: Asset) {
    const response = await fetch(`/api/media/${asset.id}`, {
      method: "PATCH",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ alt_text: asset.alt_text, caption: asset.caption }),
    });
    setMessage(response.ok ? "Media metadata saved." : "Media metadata update failed.");
  }

  async function deleteAsset(asset: Asset) {
    if (!window.confirm(`Move ${asset.original_filename} to deleted state?`)) return;
    const response = await fetch(`/api/media/${asset.id}`, { method: "DELETE" });
    if (response.ok) {
      setAssets((items) => items.filter((item) => item.id !== asset.id));
      setSelected(null);
      setMessage("Media moved to deleted state.");
    } else {
      setMessage("Media deletion failed.");
    }
  }

  return (
    <main className="media-manager">
      <header>
        <div>
          <h1>Media Library</h1>
          <p>Upload, resize, optimize, caption, and reuse tenant media.</p>
        </div>
        {message && <p role="status">{message}</p>}
      </header>

      <section className="upload-panel">
        <form onSubmit={upload}>
          <label>File<input name="file" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/avif,video/mp4,application/pdf" required /></label>
          <label>Alt text<input name="alt_text" maxLength={1000} placeholder="Meaningful description" /></label>
          <label>Caption<input name="caption" maxLength={2000} /></label>
          <button type="submit">Upload</button>
        </form>
        <label>Search<input value={query} onChange={(event) => { setQuery(event.target.value); void loadAssets(event.target.value); }} placeholder="Filename, alt text, or caption" /></label>
      </section>

      <div className="media-layout">
        <section className="asset-grid" aria-label="Media assets">
          {assets.map((asset) => (
            <article key={asset.id} className={selected?.id === asset.id ? "selected" : ""} onClick={() => setSelected(asset)}>
              {asset.mime_type.startsWith("image/") ? (
                <img src={`/api/media/files/${asset.id}`} alt={asset.alt_text ?? asset.original_filename} />
              ) : (
                <div className="file-preview"><strong>{asset.original_filename}</strong><small>{asset.mime_type}</small></div>
              )}
              <div className="asset-caption"><strong>{asset.original_filename}</strong><small>{asset.width && asset.height ? `${asset.width}×${asset.height} · ` : ""}{formatBytes(asset.byte_size)}</small></div>
            </article>
          ))}
          {assets.length === 0 && <p>No media assets found.</p>}
        </section>

        <aside className="asset-details">
          {selected ? (
            <>
              <h2>Asset details</h2>
              {selected.mime_type.startsWith("image/") && (
                <img src={`/api/media/files/${selected.id}`} alt={selected.alt_text ?? selected.original_filename} />
              )}
              <label>Alt text<textarea value={selected.alt_text ?? ""} onChange={(event) => setSelected({ ...selected, alt_text: event.target.value })} /></label>
              <label>Caption<textarea value={selected.caption ?? ""} onChange={(event) => setSelected({ ...selected, caption: event.target.value })} /></label>
              <p><strong>Original:</strong> {selected.original_filename}</p>
              <p><strong>Size:</strong> {formatBytes(selected.byte_size)}</p>
              {selected.derivatives && selected.derivatives.length > 0 && (
                <div>
                  <h3>Generated derivatives</h3>
                  <ul>{selected.derivatives.map((derivative) => (
                    <li key={derivative.id}><a href={`/api/media/derivatives/${derivative.public_url.split("/").slice(-3).join("/")}`} target="_blank" rel="noreferrer">{derivative.derivative_type} · {derivative.width}px · {derivative.mime_type}</a></li>
                  ))}</ul>
                </div>
              )}
              <button type="button" onClick={() => void updateAsset(selected)}>Save metadata</button>
              <button type="button" className="danger" onClick={() => void deleteAsset(selected)}>Delete</button>
            </>
          ) : <p>Select an asset to view details.</p>}
        </aside>
      </div>

      <style jsx>{`
        .media-manager { max-width:1180px; margin:0 auto; padding:24px; font-family:Inter,system-ui,sans-serif; }
        header { display:flex; justify-content:space-between; align-items:flex-start; }
        .upload-panel { display:grid; grid-template-columns:minmax(0,1fr) 280px; gap:16px; border:1px solid #dbe2ea; border-radius:10px; padding:12px; margin-bottom:16px; }
        .upload-panel form { display:grid; grid-template-columns:1fr 1fr 1fr auto; align-items:end; gap:8px; }
        .upload-panel label,.asset-details label { display:grid; gap:5px; }
        input,textarea,button { box-sizing:border-box; padding:8px; }
        textarea { min-height:80px; }
        .media-layout { display:grid; grid-template-columns:minmax(0,1fr) 300px; gap:16px; }
        .asset-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(150px,1fr)); gap:12px; align-content:start; }
        .asset-grid article { border:1px solid #dbe2ea; border-radius:8px; overflow:hidden; cursor:pointer; background:white; }
        .asset-grid article.selected { outline:3px solid #2563eb; }
        .asset-grid img { display:block; width:100%; height:150px; object-fit:cover; background:#f1f5f9; }
        .file-preview { height:150px; display:grid; place-items:center; text-align:center; background:#eef2f7; padding:12px; }
        .asset-caption { display:grid; padding:8px; }
        .asset-details { border:1px solid #dbe2ea; border-radius:10px; padding:12px; min-height:300px; }
        .asset-details img { max-width:100%; max-height:220px; object-fit:contain; }
        .asset-details button { margin:8px 8px 0 0; }
        .danger { color:#b91c1c; }
        @media(max-width:900px){ .upload-panel{grid-template-columns:1fr}.upload-panel form{grid-template-columns:1fr}.media-layout{grid-template-columns:1fr}.asset-details{order:-1} }
      `}</style>
    </main>
  );
}

function formatBytes(bytes: number) {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}
