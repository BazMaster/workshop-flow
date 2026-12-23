# 2. One address and a session cookie

**Problem.** The Nuxt app, the API and the WebSocket server must know who the person is.

**Options.**
1. Separate addresses with CORS and API tokens.
2. A Nuxt server in front of the API.
3. One web server for everything and Laravel's own session cookie.

**Choice.** Option 3. FrankenPHP serves the static Nuxt build and the API, and passes `/app/*` to Reverb. The cookie is `HttpOnly`, so a script cannot read it. Laravel's request forgery protection covers the rest. Sanctum is not needed.

The app is an internal tool behind a sign-in, so it gains nothing from server rendering.

**Cost.** Other programs cannot use the API without a browser session. If that is needed, tokens can be added next to the cookie.
