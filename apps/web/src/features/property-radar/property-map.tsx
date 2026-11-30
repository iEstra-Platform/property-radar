"use client";
import { useEffect, useRef, useState } from "react";
import type { Map as LeafletMap } from "leaflet";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData } from "@propertyradar/api-client/react";
import type {
  ApiSuccess,
  CatalogSettings,
  MapCluster,
} from "@propertyradar/shared-types";
export default function PropertyMap({ filters }: { filters: string }) {
  const element = useRef<HTMLDivElement>(null);
  const map = useRef<LeafletMap | null>(null);
  const filterRef = useRef(filters);
  const refresh = useRef<(() => void) | null>(null);
  const [message, setMessage] = useState("Loading mapped offers…");
  const [error, setError] = useState("");
  const settings = useApiData<ApiSuccess<CatalogSettings>>("/catalog/settings");
  const config = settings.data?.data.map;
  useEffect(() => {
    filterRef.current = filters;
    refresh.current?.();
  }, [filters]);
  useEffect(() => {
    if (!element.current || !config) return;
    let disposed = false;
    let controller: AbortController | undefined;
    let timer: ReturnType<typeof setTimeout> | undefined;
    void import("leaflet").then((L) => {
      if (disposed || !element.current) return;
      const instance = L.map(element.current, {
        minZoom: 8,
        maxZoom: 18,
      }).setView([config.latitude, config.longitude], config.zoom);
      map.current = instance;
      if (config.tile_url)
        L.tileLayer(config.tile_url, {
          attribution: config.attribution,
          maxZoom: 18,
          referrerPolicy: "strict-origin-when-cross-origin",
        }).addTo(instance);
      const markers = L.layerGroup().addTo(instance);
      const load = async () => {
        controller?.abort();
        controller = new AbortController();
        const bounds = instance.getBounds();
        const params = new URLSearchParams(filterRef.current);
        params.delete("cursor");
        params.set("west", String(bounds.getWest()));
        params.set("east", String(bounds.getEast()));
        params.set("south", String(bounds.getSouth()));
        params.set("north", String(bounds.getNorth()));
        try {
          const { data } = await api<
            ApiSuccess<{
              clusters: MapCluster[];
              truncated: boolean;
              coordinate_notice: string;
            }>
          >(`/properties/map?${params}`, { signal: controller.signal });
          if (disposed) return;
          markers.clearLayers();
          setError("");
          setMessage(
            data.truncated
              ? "Some results are grouped or omitted. Zoom in for more detail."
              : data.clusters.length
                ? data.coordinate_notice
                : "No published offers with authorized map locations in this area.",
          );
          data.clusters.forEach((cluster) => {
            const marker = L.circleMarker(
              [cluster.latitude, cluster.longitude],
              {
                radius: cluster.count > 1 ? 18 : 8,
                color: "#173D35",
                fillColor: "#338B75",
                fillOpacity: 0.9,
                weight: 1,
              },
            ).addTo(markers);
            const content = document.createElement("div");
            if (cluster.slug) {
              const link = document.createElement("a");
              link.href = `/properties/${encodeURIComponent(cluster.slug)}`;
              link.textContent = "View property";
              content.append(link);
            } else {
              const button = document.createElement("button");
              button.textContent = `${cluster.count} offers · zoom in`;
              button.onclick = () =>
                instance.setView(
                  [cluster.latitude, cluster.longitude],
                  Math.min(instance.getZoom() + 2, 18),
                );
              content.append(button);
            }
            marker.bindPopup(content);
            if (cluster.count > 1)
              marker.bindTooltip(String(cluster.count), {
                permanent: true,
                direction: "center",
                className: "map-cluster-count",
              });
          });
        } catch (error) {
          if (!controller.signal.aborted && !disposed)
            setError(errorMessage(error));
        }
      };
      const queue = () => {
        clearTimeout(timer);
        timer = setTimeout(() => void load(), 350);
      };
      refresh.current = queue;
      instance.on("moveend", queue);
      void load();
    });
    return () => {
      disposed = true;
      clearTimeout(timer);
      controller?.abort();
      refresh.current = null;
      map.current?.remove();
      map.current = null;
    };
  }, [config]);
  return (
    <section aria-label="Property map">
      <p role="status">{message}</p>
      {(error || settings.error) && (
        <p role="alert">{error || settings.error}</p>
      )}
      <div
        ref={element}
        className="property-map"
        aria-label="Map of published property offers"
      />
      <p className="property-provenance">
        <a
          href="https://www.openstreetmap.org/fixthemap"
          target="_blank"
          rel="noopener noreferrer"
        >
          Report a map issue
        </a>
      </p>
    </section>
  );
}
