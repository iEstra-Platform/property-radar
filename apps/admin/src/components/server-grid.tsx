"use client";
import { useState } from "react";
import { keepPreviousData, useQuery } from "@tanstack/react-query";
import { Alert, Box, Button, Stack } from "@mui/material";
import {
  DataGrid,
  type GridColDef,
  type GridValidRowModel,
  type GridPaginationModel,
  type GridSortModel,
  type GridFilterModel,
} from "@mui/x-data-grid";
export interface GridRequest {
  page: number;
  perPage: number;
  sort: GridSortModel;
  filter: GridFilterModel;
}
export interface GridPage<T> {
  rows: T[];
  total?: number | null;
  hasNextPage?: boolean;
}
export function boundGridRequest(
  pagination: GridPaginationModel,
  sort: GridSortModel,
  filter: GridFilterModel,
  allowedFields: readonly string[],
): GridRequest {
  return {
    page: Math.min(1000, Math.max(1, pagination.page + 1)),
    perPage: Math.min(100, Math.max(1, pagination.pageSize)),
    sort: sort.filter((item) => allowedFields.includes(item.field)).slice(0, 1),
    filter: {
      ...filter,
      items: filter.items
        .filter((item) => allowedFields.includes(item.field))
        .slice(0, 1),
    },
  };
}
export function ServerGrid<T extends GridValidRowModel>({
  resource,
  columns,
  allowedFields,
  load,
  selectedIds,
  onSelect,
  onRowClick,
}: {
  resource: string;
  columns: GridColDef<T>[];
  allowedFields: readonly string[];
  selectedIds?: string[];
  onSelect?: (ids: string[]) => void;
  onRowClick?: (row: T) => void;
  load: (request: GridRequest, signal: AbortSignal) => Promise<GridPage<T>>;
}) {
  const [pagination, setPagination] = useState<GridPaginationModel>({
    page: 0,
    pageSize: 25,
  });
  const [sort, setSort] = useState<GridSortModel>([]);
  const [filter, setFilter] = useState<GridFilterModel>({ items: [] });
  const request = boundGridRequest(pagination, sort, filter, allowedFields);
  const query = useQuery({
    queryKey: ["grid", resource, request],
    queryFn: ({ signal }) => load(request, signal),
    placeholderData: keepPreviousData,
  });
  return (
    <Box>
      {query.isError && <Alert severity="error" action={<Button color="inherit" size="small" onClick={() => void query.refetch()}>Retry</Button>}>Unable to load records.</Alert>}
      <Stack direction="row" sx={{ justifyContent: "flex-end", mb: 1 }}><Button size="small" onClick={() => void query.refetch()} disabled={query.isFetching}>Refresh</Button></Stack>
      <Box sx={{ height: "clamp(420px, 65vh, 760px)", width: "100%" }}>
        <DataGrid
          rows={query.data?.rows ?? []}
          checkboxSelection={!!onSelect}
          disableRowSelectionExcludeModel
          keepNonExistentRowsSelected
          rowSelectionModel={
            selectedIds
              ? { type: "include", ids: new Set(selectedIds) }
              : undefined
          }
          onRowSelectionModelChange={
            onSelect
              ? (model) => onSelect([...model.ids].map(String))
              : undefined
          }
          columns={columns}
          onRowClick={onRowClick ? (params) => onRowClick(params.row) : undefined}
          rowCount={
            query.data?.total == null || query.data.total === -1
              ? -1
              : Math.min(query.data?.total ?? 0, request.perPage * 1000)
          }
          paginationMeta={{ hasNextPage: query.data?.hasNextPage ?? false }}
          loading={query.isFetching}
          paginationMode="server"
          sortingMode="server"
          filterMode="server"
          paginationModel={pagination}
          onPaginationModelChange={setPagination}
          sortModel={sort}
          onSortModelChange={(value) => {
            setSort(value);
            setPagination((p) => ({ ...p, page: 0 }));
          }}
          filterModel={filter}
          onFilterModelChange={(value) => {
            setFilter(value);
            setPagination((p) => ({ ...p, page: 0 }));
          }}
          filterDebounceMs={350}
          pageSizeOptions={[25, 50, 100]}
          disableRowSelectionOnClick
          disableColumnSelector
          disableDensitySelector
        />
      </Box>
    </Box>
  );
}
