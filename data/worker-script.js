// Cloudflare Worker for the Super Preloader for Cloudflare WordPress plugin by WP Fix Fast
// Securely preloads and caches target URLs at the Cloudflare edge
// Plugin is intended to work with Webshare.io proxies
// Requires ?url= and valid ?token= based on SHA-256 HMAC-like hash of the URL and secret.
// The secret is bound as the SECRET environment variable at deploy time.
// Visit https://wpfixfast.com/blog/preload-cloudflare-cache/ for more details

// Reported to the plugin so it can tell when this script is outdated.
// Must match WPFF_SP_WORKER_VERSION in the plugin.
const WORKER_VERSION = '2'

async function sha256(input) {
  const encoder = new TextEncoder()
  const data = encoder.encode(input)
  const hashBuffer = await crypto.subtle.digest('SHA-256', data)
  const hashArray = Array.from(new Uint8Array(hashBuffer))
  return hashArray.map(b => b.toString(16).padStart(2, '0')).join('')
}

export default {
  async fetch(request, env) {
    const url = new URL(request.url)
    const targetUrl = url.searchParams.get('url')
    const token = url.searchParams.get('token')

    if (!targetUrl) {
      return new Response('Missing ?url= param', { status: 400 })
    }

    const expectedToken = await sha256(targetUrl + env.SECRET)
    if (token !== expectedToken) {
      return new Response('Invalid token', { status: 401 })
    }

    // Always fetch through the zone's edge cache — this request is what warms it.
    // The Cache API (caches.default) is deliberately not used: on workers.dev it is
    // scoped to the workers.dev zone, so visitors never hit it and zone purges never clear it.
    const originResponse = await fetch(targetUrl, {
      headers: {
        'User-Agent': 'WP Fix Fast Super Preloader/1.0',
      },
      cf: { cacheEverything: true }
    })

    // Drain the body so the edge finishes writing the response to cache
    await originResponse.arrayBuffer()

    const cacheStatus = originResponse.headers.get('cf-cache-status') || 'UNKNOWN'
    return new Response(`Edge cache: ${cacheStatus}`, {
      status: 200,
      headers: {
        'cf-ray': request.headers.get('cf-ray') || '',
        'x-wpff-worker-version': WORKER_VERSION
      }
    })
  }
}
