FROM node:24.14.0-bookworm-slim
RUN npm install --global pnpm@11.25.0
WORKDIR /repo
RUN chown node:node /repo
COPY --chown=node:node package.json pnpm-lock.yaml pnpm-workspace.yaml ./
COPY --chown=node:node apps/web/package.json ./apps/web/package.json
COPY --chown=node:node apps/admin/package.json ./apps/admin/package.json
COPY --chown=node:node packages/api-client/package.json ./packages/api-client/package.json
COPY --chown=node:node packages/design-tokens/package.json ./packages/design-tokens/package.json
COPY --chown=node:node packages/shared-types/package.json ./packages/shared-types/package.json
COPY --chown=node:node packages/validation/package.json ./packages/validation/package.json
USER node
RUN pnpm install --frozen-lockfile
COPY --chown=node:node tsconfig.base.json ./
COPY --chown=node:node packages ./packages
COPY --chown=node:node apps/web ./apps/web
COPY --chown=node:node apps/admin ./apps/admin
EXPOSE 3000 3001
