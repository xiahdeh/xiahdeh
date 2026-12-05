/**
 * `X-API-Key` authentication and role checks. A client sees only what its role
 * allows; unknown or revoked keys all get the same 401.
 */
export function createAuth(clients) {
  return {
    authenticate(req, res, next) {
      const client = clients.authenticate(req.get('x-api-key'));
      if (!client) return res.status(401).json({ error: 'invalid_api_key' });
      req.client = client;
      next();
    },

    requireRole: (...roles) => (req, res, next) => (
      roles.includes(req.client.role) ? next() : res.status(403).json({ error: 'forbidden' })
    ),
  };
}
