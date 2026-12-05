FROM node:24-bookworm-slim

ENV NODE_ENV=production

WORKDIR /app

# package-lock.json is committed: `npm ci` gives reproducible installs.
COPY package.json package-lock.json ./
RUN npm ci --omit=dev && npm cache clean --force

# Headless Chromium for the `browser` step (EcoIndex + axe-core). Only the headless shell is installed,
# with the system libraries it needs; the browsers live outside the app so any user can read them.
ENV PLAYWRIGHT_BROWSERS_PATH=/ms-playwright
RUN npx playwright-core install --with-deps chromium-headless-shell \
    && chmod -R a+rX /ms-playwright \
    && rm -rf /var/lib/apt/lists/* /root/.npm

COPY . .

# The database and reports live on the bind-mounted /app/data volume.
# Any new writable directory must be created and chowned here, before `USER node`.
RUN mkdir -p /app/data && chown node:node /app/data

USER node

EXPOSE 3001

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
  CMD node -e "fetch('http://127.0.0.1:' + (process.env.PORT || 3001) + '/health').then(r => process.exit(r.ok ? 0 : 1)).catch(() => process.exit(1))"

CMD ["node", "server.js"]
