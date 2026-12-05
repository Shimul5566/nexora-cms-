"use client";

import { useEffect, useState, type FormEvent } from "react";

type Plugin = {
  id: string;
  slug: string;
  name: string;
  package_name: string;
  version: string;
  description: string | null;
  status: "installed" | "enabled" | "disabled" | "error" | "uninstalled";
  permissions: Array<{ id: string; permission_key: string; label: string }>;
  widgets: Array<{ id: string; widget_key: string; name: string; renderer: string; status: string }>;
  gateways: Array<{ id: string; gateway_key: string; name: string; gateway_type: string; active: boolean }>;
  lifecycle: Array<{ id: string; event: string; status: string; created_at: string }>;
};

export default function PluginManager() {
  const [plugins, setPlugins] = useState<Plugin[]>([]);
  const [message, setMessage] = useState("");

  useEffect(() => { void loadPlugins(); }, []);

  async function loadPlugins() {
    const response = await fetch("/api/plugins");
    if (!response.ok) return;
    setPlugins(((await response.json()) as { plugins: Plugin[] }).plugins);
  }

  async function install(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/plugins", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        slug: form.get("slug"),
        name: form.get("name"),
        package_name: form.get("package_name"),
        version: form.get("version"),
        description: form.get("description"),
        manifest: { capabilities: String(form.get("capabilities") ?? "").split(",").map((value) => value.trim()).filter(Boolean) },
        permissions: [],
        widgets: [],
        gateways: [],
      }),
    });
    const result = (await response.json()) as { message?: string };
    setMessage(response.ok ? "Plugin registered." : result.message ?? "Plugin registration failed.");
    if (response.ok) await loadPlugins();
  }

  async function setStatus(plugin: Plugin, status: "enabled" | "disabled" | "uninstalled") {
    const response = await fetch(`/api/plugins/${plugin.id}/status`, {
      method: "PATCH",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ status }),
    });
    setMessage(response.ok ? `Plugin ${status}.` : "Lifecycle operation failed.");
    if (response.ok) await loadPlugins();
  }

  async function registerWidget(event: FormEvent<HTMLFormElement>, pluginId: string) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch(`/api/plugins/${pluginId}/widgets`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        widget_key: form.get("widget_key"),
        name: form.get("widget_name"),
        renderer: form.get("renderer"),
        configuration_schema: { type: "object", properties: {} },
      }),
    });
    setMessage(response.ok ? "Custom widget registered." : "Widget registration failed.");
    if (response.ok) await loadPlugins();
  }

  async function registerGateway(event: FormEvent<HTMLFormElement>, pluginId: string) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch(`/api/plugins/${pluginId}/gateways`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        gateway_key: form.get("gateway_key"),
        name: form.get("gateway_name"),
        gateway_type: form.get("gateway_type"),
        configuration: {},
        active: false,
      }),
    });
    setMessage(response.ok ? "Gateway registered." : "Gateway registration failed.");
    if (response.ok) await loadPlugins();
  }

  return (
    <main className="plugins">
      <header><div><h1>Extensions & plugins</h1><p>Lifecycle, permissions, widgets, and gateways</p></div>{message && <p role="status">{message}</p>}</header>
      <section>
        <h2>Register plugin package</h2>
        <form onSubmit={install} className="grid-form">
          <label>Slug<input name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" /></label>
          <label>Name<input name="name" required /></label>
          <label>Package name<input name="package_name" required placeholder="@vendor/plugin" /></label>
          <label>Version<input name="version" required defaultValue="1.0.0" /></label>
          <label className="wide">Description<textarea name="description" /></label>
          <label className="wide">Capabilities (comma separated)<input name="capabilities" placeholder="widget,payment,gateway" /></label>
          <button type="submit">Install plugin</button>
        </form>
      </section>
      <section className="plugin-grid">
        {plugins.map((plugin) => (
          <article key={plugin.id}>
            <header><div><h2>{plugin.name}</h2><small>{plugin.package_name} · v{plugin.version}</small></div><strong className={`status ${plugin.status}`}>{plugin.status}</strong></header>
            <p>{plugin.description ?? "No description."}</p>
            <div className="lifecycle">
              <button type="button" onClick={() => void setStatus(plugin, "enabled")} disabled={plugin.status === "enabled"}>Enable</button>
              <button type="button" onClick={() => void setStatus(plugin, "disabled")} disabled={plugin.status === "disabled"}>Disable</button>
              <button type="button" onClick={() => void setStatus(plugin, "uninstalled")} disabled={plugin.status === "uninstalled"}>Uninstall</button>
            </div>
            <details>
              <summary>Custom widgets ({plugin.widgets.length})</summary>
              <ul>{plugin.widgets.map((widget) => <li key={widget.id}><strong>{widget.name}</strong> · {widget.widget_key} · {widget.renderer}</li>)}</ul>
              <form onSubmit={(event) => void registerWidget(event, plugin.id)} className="small-form">
                <input name="widget_key" placeholder="widget_key" required />
                <input name="widget_name" placeholder="Widget name" required />
                <input name="renderer" placeholder="renderer/component/path" required />
                <button type="submit">Register widget</button>
              </form>
            </details>
            <details>
              <summary>Custom gateways ({plugin.gateways.length})</summary>
              <ul>{plugin.gateways.map((gateway) => <li key={gateway.id}><strong>{gateway.name}</strong> · {gateway.gateway_key} · {gateway.gateway_type} · {gateway.active ? "active" : "inactive"}</li>)}</ul>
              <form onSubmit={(event) => void registerGateway(event, plugin.id)} className="small-form">
                <input name="gateway_key" placeholder="gateway_key" required />
                <input name="gateway_name" placeholder="Gateway name" required />
                <select name="gateway_type"><option value="payment">payment</option><option value="shipping">shipping</option><option value="tax">tax</option><option value="notification">notification</option><option value="custom">custom</option></select>
                <button type="submit">Register gateway</button>
              </form>
            </details>
            <details>
              <summary>Lifecycle</summary>
              <ol>{plugin.lifecycle.map((event) => <li key={event.id}>{event.event} · {event.status} · {event.created_at}</li>)}</ol>
            </details>
          </article>
        ))}
      </section>

      <style jsx>{`
        .plugins { max-width:1180px; margin:0 auto; padding:24px; font-family:Inter,system-ui,sans-serif; }
        header { display:flex; justify-content:space-between; align-items:flex-start; }
        .grid-form { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; }
        .grid-form label { display:grid; gap:5px; }
        .grid-form .wide { grid-column:1/-1; }
        input,textarea,select,button { box-sizing:border-box; padding:8px; }
        textarea { min-height:70px; }
        .plugin-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(300px,1fr)); gap:14px; margin-top:16px; }
        article { border:1px solid #dbe2ea; border-radius:10px; padding:14px; }
        article header { display:flex; align-items:center; }
        .status { border-radius:999px; border:1px solid #94a3b8; padding:4px 8px; text-transform:uppercase; }
        .status.enabled { background:#dcfce7; border-color:#86efac; }
        .status.disabled,.status.uninstalled { background:#f1f5f9; }
        .lifecycle { display:flex; gap:6px; }
        details { margin-top:10px; }
        .small-form { display:grid; gap:6px; margin-top:8px; }
        @media(max-width:760px){ .grid-form{grid-template-columns:1fr}.wide{grid-column:auto}.plugin-grid{grid-template-columns:1fr} }
      `}</style>
    </main>
  );
}
