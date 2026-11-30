FROM python:3.13.12-slim
COPY --from=ghcr.io/astral-sh/uv:0.13.10 /uv /usr/local/bin/uv
RUN useradd --uid 1000 --create-home worker
WORKDIR /app
COPY --chown=worker:worker apps/workers/ .
RUN chown worker:worker /app
USER worker
RUN uv sync --frozen
ENV PATH="/app/.venv/bin:$PATH" PYTHONUNBUFFERED=1
CMD ["python", "-m", "propertyradar_workers"]
