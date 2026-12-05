"use client";

import Link from "next/link";
import { useEffect, useState } from "react";

const destinations = [
  {
    href: "/dashboard",
    icon: "◫",
    eyebrow: "WORKSPACE",
    title: "Admin dashboard",
    description: "See your business at a glance and manage everything in one place.",
    action: "Open dashboard",
    tone: "violet",
  },
  {
    href: "/builder",
    icon: "✳",
    eyebrow: "DESIGN",
    title: "Visual page builder",
    description: "Design beautiful, responsive pages with a flexible drag-and-drop canvas.",
    action: "Launch builder",
    tone: "blue",
  },
  {
    href: "/store",
    icon: "▣",
    eyebrow: "COMMERCE",
    title: "Storefront & products",
    description: "Explore a polished storefront and the products powering your shop.",
    action: "Preview storefront",
    tone: "orange",
  },
  {
    href: "/ai-studio",
    icon: "✧",
    eyebrow: "INTELLIGENCE",
    title: "AI & SEO studio",
    description: "Create a site with AI and grow your visibility across search and AI.",
    action: "Open AI studio",
    tone: "green",
  },
];

export default function HomePage() {
  const [theme, setTheme] = useState<"light" | "dark">("light");

  useEffect(() => {
    const savedTheme = window.localStorage.getItem("nexora-theme");
    const preferred = savedTheme === "dark" ? "dark" : "light";
    setTheme(preferred);
    document.documentElement.dataset.theme = preferred;
  }, []);

  function toggleTheme() {
    const nextTheme = theme === "light" ? "dark" : "light";
    setTheme(nextTheme);
    document.documentElement.dataset.theme = nextTheme;
    window.localStorage.setItem("nexora-theme", nextTheme);
  }

  return (
    <main className="home-shell">
      <header className="home-nav">
        <Link className="brand-lockup" href="/" aria-label="Nexora home">
          <span className="brand-mark">n</span>
          <span>Nexora</span>
        </Link>
        <div className="home-nav-actions">
          <span className="preview-pill"><span /> Preview workspace</span>
          <button className="icon-button theme-toggle" type="button" onClick={toggleTheme} aria-label={`Switch to ${theme === "light" ? "dark" : "light"} mode`}>
            {theme === "light" ? "☾" : "☀"}
          </button>
          <Link className="quiet-link" href="/login">Sign in <span aria-hidden="true">↗</span></Link>
        </div>
      </header>

      <section className="hero-section">
        <div className="hero-copy">
          <p className="eyebrow"><span className="eyebrow-line" /> YOUR DIGITAL BUSINESS, IN SYNC</p>
          <h1>One workspace.<br /><span>Infinite possibility.</span></h1>
          <p className="hero-description">
            Create a standout storefront, publish with confidence, and grow your reach — all from one beautifully connected platform.
          </p>
          <div className="hero-actions">
            <Link className="button button-primary" href="/dashboard">Explore your workspace <span aria-hidden="true">→</span></Link>
            <Link className="button button-secondary" href="/builder"><span aria-hidden="true">▶</span> Try the page builder</Link>
          </div>
          <div className="hero-note"><span className="status-dot" /> Demo workspace is ready <span className="note-divider">·</span> No setup required</div>
        </div>
        <div className="hero-art" aria-label="Preview of the Nexora analytics dashboard">
          <div className="art-glow" />
          <div className="preview-window">
            <div className="preview-window-bar"><div className="window-dots"><i /><i /><i /></div><span>nexora.app / overview</span><span className="preview-live">LIVE PREVIEW</span></div>
            <div className="preview-content">
              <div className="preview-sidebar"><b className="mini-logo">n</b><span className="mini-active">▦</span><span>▤</span><span>▣</span><span>✧</span><span className="mini-avatar">JD</span></div>
              <div className="preview-dashboard">
                <div className="mini-greeting"><div><span>MONDAY, MAY 20</span><strong>Good morning, Jordan <em>✦</em></strong></div><b>＋ New project</b></div>
                <div className="mini-stat-grid">
                  <div className="mini-stat"><span>Total revenue</span><strong>$48,294</strong><small>↗ 12.8% <i>vs. last month</i></small><div className="mini-chart chart-purple"><b /><b /><b /><b /><b /><b /><b /></div></div>
                  <div className="mini-stat"><span>Active visitors</span><strong>2,847</strong><small>↗ 8.2% <i>this week</i></small><div className="mini-chart chart-blue"><b /><b /><b /><b /><b /><b /><b /></div></div>
                </div>
                <div className="mini-lower">
                  <div className="mini-activity"><span>Recent activity</span><div><i className="activity-icon purple">◈</i><b>New order received</b><small>Just now</small></div><div><i className="activity-icon blue">✳</i><b>Homepage published</b><small>12 min ago</small></div><div><i className="activity-icon green">↗</i><b>Visibility score improved</b><small>1 hr ago</small></div></div>
                  <div className="mini-score"><span>AI visibility</span><strong>86<span>/100</span></strong><div className="score-ring"><i /></div><small>Looking good!</small></div>
                </div>
              </div>
            </div>
          </div>
          <div className="floating-chip chip-one"><span>✦</span> Your store is growing <b>↗ 18%</b></div>
          <div className="floating-chip chip-two"><span className="chip-check">✓</span> Page published <b>just now</b></div>
        </div>
      </section>

      <section className="launch-section" aria-labelledby="launch-title">
        <div className="section-heading">
          <div><p className="eyebrow">YOUR WORKSPACE, YOUR WAY</p><h2 id="launch-title">Jump right in</h2></div>
          <p>Pick up where inspiration takes you.<br />Everything you need is one click away.</p>
        </div>
        <div className="destination-grid">
          {destinations.map((destination, index) => (
            <Link className={`destination-card ${destination.tone}`} href={destination.href} key={destination.href}>
              <div className="card-topline"><span className="destination-icon">{destination.icon}</span><span className="card-index">0{index + 1}</span></div>
              <p className="eyebrow">{destination.eyebrow}</p>
              <h3>{destination.title}</h3>
              <p className="destination-description">{destination.description}</p>
              <span className="destination-action">{destination.action}<span aria-hidden="true">↗</span></span>
            </Link>
          ))}
        </div>
      </section>

      <footer className="home-footer">
        <div className="brand-lockup"><span className="brand-mark">n</span><span>Nexora</span></div>
        <span>Everything you need to build what&apos;s next.</span>
        <div><Link href="/login">Sign in</Link><span>© 2025 Nexora</span></div>
      </footer>
    </main>
  );
}
