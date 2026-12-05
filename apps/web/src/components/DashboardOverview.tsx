import Link from "next/link";

const metrics = [
  { label: "Total revenue", value: "$48,294", trend: "+12.8%", note: "vs. last month", icon: "$", href: "/dashboard/store" },
  { label: "Active visitors", value: "2,847", trend: "+8.2%", note: "vs. last week", icon: "◉", href: "/dashboard/seo" },
  { label: "AI visibility score", value: "86", trend: "+4 pts", note: "this month", icon: "✧", href: "/dashboard/seo" },
  { label: "Low-stock alerts", value: "3", trend: "Needs attention", note: "across 2 products", icon: "!", href: "/dashboard/store" },
];

const orders = [
  { initials: "SC", name: "Sophie Chen", item: "Everyday Tote", date: "May 20, 2025", amount: "$64.00", status: "Paid" },
  { initials: "MR", name: "Marcus Reed", item: "Studio Bottle × 2", date: "May 20, 2025", amount: "$52.00", status: "Processing" },
  { initials: "AL", name: "Ava Lewis", item: "Weekend Bundle", date: "May 19, 2025", amount: "$118.00", status: "Paid" },
  { initials: "JW", name: "Jamie Wilson", item: "Everyday Tote", date: "May 19, 2025", amount: "$64.00", status: "Pending" },
];

export default function DashboardOverview({ workspaceName = "Studio North" }: { workspaceName?: string }) {
  return (
    <>
      <div className="page-heading-row">
        <div><h1>Good morning, Jordan <span aria-hidden="true">✦</span></h1><p>Here&apos;s what&apos;s happening with {workspaceName} today.</p></div>
        <Link className="button-small" href="/builder"><span aria-hidden="true">＋</span> Create something</Link>
      </div>
      <p className="overview-kicker">MONDAY, MAY 20, 2025 <span aria-hidden="true"> · </span> Overview</p>

      <section className="metric-grid" aria-label="Workspace metrics">
        {metrics.map((metric) => (
          <Link className="metric-card" href={metric.href} key={metric.label}>
            <div className="metric-card-top"><span>{metric.label}</span><span className="metric-symbol">{metric.icon}</span></div>
            <strong className="metric-value">{metric.value}</strong>
            <span className="metric-trend">{metric.trend}<span>{metric.note}</span></span>
          </Link>
        ))}
      </section>

      <div className="dashboard-grid">
        <section className="dashboard-panel">
          <div className="panel-heading-row"><h2>Recent orders</h2><Link href="/dashboard/store">View all orders <span aria-hidden="true">→</span></Link></div>
          <div className="table-overflow">
            <table className="orders-table">
              <thead><tr><th>Customer</th><th>Product</th><th>Date</th><th>Amount</th><th>Status</th></tr></thead>
              <tbody>
                {orders.map((order) => (
                  <tr key={`${order.name}-${order.item}`}>
                    <td><span className="order-customer"><span className="order-initials">{order.initials}</span>{order.name}</span></td>
                    <td>{order.item}</td><td>{order.date}</td><td><strong>{order.amount}</strong></td>
                    <td><span className={`order-status${order.status === "Pending" ? " pending" : ""}`}>{order.status}</span></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>

        <section className="dashboard-panel">
          <div className="panel-heading-row"><h2>Quick actions</h2><span className="overview-kicker">SHORTCUTS</span></div>
          <div className="quick-actions">
            <Link className="quick-action" href="/builder"><span className="quick-action-icon">✳</span><span><strong>Design a new page</strong><small>Bring your next idea to life</small></span><span>→</span></Link>
            <Link className="quick-action" href="/dashboard/store"><span className="quick-action-icon">＋</span><span><strong>Add a product</strong><small>Expand your storefront</small></span><span>→</span></Link>
            <Link className="quick-action" href="/ai-studio"><span className="quick-action-icon">✧</span><span><strong>Generate with AI</strong><small>Create content in seconds</small></span><span>→</span></Link>
          </div>
        </section>
      </div>
      <div className="demo-notice"><span>✦</span><strong>Preview mode</strong> You&apos;re exploring a live demo workspace. Your changes won&apos;t affect a real store.</div>
      <footer className="workspace-footer">Nexora workspace <span aria-hidden="true">·</span> A calmer way to build your business.</footer>
    </>
  );
}
