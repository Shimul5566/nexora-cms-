import http from "k6/http";
import { check, sleep } from "k6";

export const options = {
  stages: [
    { duration: "30s", target: 10 },
    { duration: "2m", target: 50 },
    { duration: "30s", target: 0 },
  ],
  thresholds: {
    http_req_failed: ["rate<0.02"],
    http_req_duration: ["p(95)<750"],
  },
};

const baseUrl = __ENV.BASE_URL || "http://localhost:8000";
const tenantSlug = __ENV.TENANT_SLUG || "nexora";

export default function () {
  const headers = {
    Accept: "application/json",
    "X-Nexora-Tenant": tenantSlug,
  };

  const products = http.get(`${baseUrl}/api/store/products`, { headers });
  check(products, {
    "store catalog responds": (response) => response.status === 200,
    "store catalog is fast": (response) => response.timings.duration < 750,
  });

  const sitemap = http.get(`${baseUrl}/api/seo/sitemap.xml`, { headers });
  check(sitemap, {
    "tenant sitemap responds": (response) => response.status === 200,
  });

  const robots = http.get(`${baseUrl}/api/seo/robots.txt`, { headers });
  check(robots, {
    "tenant robots responds": (response) => response.status === 200,
  });

  sleep(1);
}
