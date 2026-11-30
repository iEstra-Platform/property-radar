"use client";
import Image from "next/image";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useEffect, useId, useMemo, useState } from "react";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData } from "@propertyradar/api-client/react";
import type { CursorPage } from "@propertyradar/shared-types";
import { Button, Input } from "../../components/atoms";
import { moneyLabel, minorToPeso, pesoToMinor } from "@propertyradar/validation";
import { Dialog } from "../../components/molecules/dialog";
import { useMobileFilters } from "../../hooks/use-mobile-filters";

type Development = {
  id: string; name: string; slug: string; status: string; developer: string;
  developer_slug: string; city: string | null; address: string | null;
  min_verified_price_minor: number | null; max_verified_price_minor: number | null;
  min_verified_monthly_equity_minor?: number | null;
  available_unit_type_count: number | null; latest_verified_construction_at: string | null;
  turnover_summary: string | null; target_turnover_at: string | null;
  last_verified_at: string | null; thumbnail_id?: string | null;
};
type Option = { id: string; name: string; development?: string };
const sections = [
  ["/condos", "All developments", ""], ["/condos/upcoming", "Upcoming", "upcoming_launch"],
  ["/condos/pre-selling", "Pre-selling", "pre_selling"], ["/condos/under-construction", "Under construction", "under_construction"],
  ["/condos/newly-completed", "Newly completed", "completed"], ["/condos/ready-for-occupancy", "Ready for occupancy", "ready_for_occupancy"],
  ["/condos/turnover", "Turnover", "turnover_ongoing"],
] as const;
const money = (minor: number | null | undefined) => minor == null ? "Price not disclosed" : moneyLabel(minor);
function MoneyFilter({label,value,onChange}:{label:string;value:string;onChange:(value:string)=>void}) {
  const [input,setInput]=useState(() => value ? minorToPeso(value) : "");
  const [error,setError]=useState("");
  return <label>{label}<Input type="text" inputMode="decimal" value={input} onChange={event=>{const next=event.target.value;setInput(next);try{const minor=pesoToMinor(next);setError("");onChange(minor===null?"":String(minor));}catch{setError("Enter a valid amount with up to two decimal places.");}}} aria-invalid={!!error}/>{error&&<span role="alert">{error}</span>}</label>;
}
function useOptions(resource: string, search: string) {
  const url = search.trim().length > 1 ? `/condos/lookups/${resource}?q=${encodeURIComponent(search.trim())}` : null;
  return useApiData<{data: Option[]}>(url);
}
function FilterLookup({label,resource,value,onChange}:{label:string;resource:string;value:string;onChange:(id:string,name:string)=>void}) {
  const inputId=useId();
  const [term,setTerm]=useState("");
  const [open,setOpen]=useState(false);
  const result=useOptions(resource,term);
  const selectedCity=useApiData<CursorPage<Option>>(resource==="cities"&&value?`/catalog/lookups/locations?id=${encodeURIComponent(value)}`:null);
  const options=result.data?.data??[];
  return <div className="condo-filter-lookup">
    <label htmlFor={inputId}>{label}</label><Input id={inputId} value={term} onFocus={()=>setOpen(true)} onChange={e=>{setTerm(e.target.value);setOpen(true);if(!e.target.value)onChange("","");}} placeholder={`Search ${label.toLowerCase()}`} />
    {value&&<p className="condo-selected">Selected: {options.find(x=>x.id===value)?.name??selectedCity.data?.data[0]?.name??(term||"Loading selection…")} <button type="button" onClick={()=>{onChange("","");setTerm("");}}>Clear</button></p>}
    {open&&options.length>0&&<ul className="condo-suggestions">{options.map(option=><li key={option.id}><button type="button" onClick={()=>{onChange(option.id,option.name);setTerm(option.name);setOpen(false);}}>{option.name}{option.development?` · ${option.development}`:""}</button></li>)}</ul>}
  </div>;
}
export function CondoDiscovery({title,status}:{title:string;status?:string}) {
  const path=usePathname(); const router=useRouter(); const params=useSearchParams(); const mobileFilters=useMobileFilters();
  const [values,setValues]=useState<Record<string,string>>({q:params.get("q")??"",developer:params.get("developer")??"",city:params.get("city")??"",unit_type:params.get("unit_type")??"",min_price:params.get("min_price")??"",max_price:params.get("max_price")??"",max_monthly_equity:params.get("max_monthly_equity")??"",turnover_from:params.get("turnover_from")??"",turnover_to:params.get("turnover_to")??"",sort:params.get("sort")??"newest"});
  const [debounced,setDebounced]=useState(values); const [cursorState,setCursorState]=useState({key:"",value:""}); const [selected,setSelected]=useState<string[]>([]); const [notice,setNotice]=useState(""); const [pending,setPending]=useState(false);
  useEffect(()=>{const timer=setTimeout(()=>setDebounced(values),300);return()=>clearTimeout(timer);},[values]);
  const filterKey=JSON.stringify([debounced,status]);const cursor=cursorState.key===filterKey?cursorState.value:"";
  const query=useMemo(()=>{const search=new URLSearchParams();Object.entries(debounced).forEach(([key,value])=>{if(value.trim())search.set(key,value.trim());});if(status)search.set("status",status);search.set("per_page","24");if(cursor)search.set("cursor",cursor);return search.toString();},[debounced,status,cursor]);
  useEffect(()=>{const q=new URLSearchParams(query);q.delete("cursor");router.replace(`${path}?${q.toString()}`,{scroll:false});},[path,query,router]);
  const result=useApiData<CursorPage<Development>>(`/condos?${query}`);
  const rows=result.data?.data??[];
  function update(key:string,value:string){setValues(old=>({...old,[key]:value}));}
  async function save(id:string){setPending(true);setNotice("");try{await api(`/condos/${id}/save`,{method:"POST",body:"{}"});setNotice("Development saved to your account.");}catch(e){setNotice(errorMessage(e));}finally{setPending(false);}}
  const filterForm = <div className="condo-filters">
      <label htmlFor="condo-query">Search developments</label><Input id="condo-query" value={values.q} onChange={e=>update("q",e.target.value)} placeholder="Project name" maxLength={120}/>
      <FilterLookup label="Developer" resource="developers" value={values.developer??""} onChange={id=>update("developer",id)}/>
      <FilterLookup label="City or municipality" resource="cities" value={values.city??""} onChange={id=>update("city",id)}/>
      <FilterLookup label="Unit type" resource="unit-types" value={values.unit_type??""} onChange={id=>update("unit_type",id)}/>
      <MoneyFilter label="Minimum price (₱)" value={values.min_price??""} onChange={value=>update("min_price",value)}/>
      <MoneyFilter label="Maximum price (₱)" value={values.max_price??""} onChange={value=>update("max_price",value)}/>
      <MoneyFilter label="Maximum monthly equity (₱)" value={values.max_monthly_equity??""} onChange={value=>update("max_monthly_equity",value)}/>
      <label>Target turnover from</label><Input type="date" value={values.turnover_from} onChange={e=>update("turnover_from",e.target.value)}/>
      <label>Target turnover to</label><Input type="date" value={values.turnover_to} onChange={e=>update("turnover_to",e.target.value)}/>
      <label htmlFor="condo-sort">Sort</label><select id="condo-sort" value={values.sort} onChange={e=>update("sort",e.target.value)}><option value="newest">Recently added</option><option value="price_low">Lowest verified price</option><option value="price_high">Highest verified price</option><option value="turnover">Target turnover</option></select>
    </div>;
  return <section className="condo-discovery">
    <div className="condo-heading"><div><p className="eyebrow">IESTRA CONDOS</p><h1>{title}</h1><p>Compare published project information, verified offer ranges and construction updates with their sources.</p></div><Link href={`/condos/compare${selected.length?`?ids=${selected.join(",")}`:""}`}>Compare developments ({selected.length}/4)</Link></div>
    <nav className="condo-categories" aria-label="Development lifecycle">{sections.map(([href,label])=><Link key={href} href={href} aria-current={path===href?"page":undefined}>{label}</Link>)}</nav>
    <div className="condo-layout"><aside aria-label="Development filters">{mobileFilters ? <Dialog title="Development filters" description="Adjust filters to update the developments." trigger={<Button type="button">Filters</Button>}>{filterForm}</Dialog> : filterForm}</aside><div className="condo-results"><div className="condo-results-meta">{!result.ready?"Loading developments…":`${rows.length} developments shown`}</div>
      {result.error&&<p role="alert" className="form-error">{result.error}</p>}{notice&&<p role="status">{notice}</p>}
      {rows.length===0&&result.ready&&!result.error&&<div className="empty-state"><h2>No matching developments</h2><p>There are no published project records for these filters. Try a broader search.</p></div>}
      <div className="condo-grid">{rows.map(item=><article className="condo-card" key={item.id}>
        <Link href={`/condos/${item.slug}`} className="condo-card-link">{item.thumbnail_id?<Image src={item.thumbnail_id} alt="" width={680} height={390} unoptimized/>:<div className="condo-image-empty">Project image unavailable</div>}
          <div className="condo-card-body"><p className="eyebrow">{item.developer}</p><h2>{item.name}</h2><p>{[item.city,item.address].filter(Boolean).join(" · ")||"Location not specified"}</p><strong>{item.min_verified_price_minor==null?"Price not disclosed":`${money(item.min_verified_price_minor)}${item.max_verified_price_minor&&item.max_verified_price_minor!==item.min_verified_price_minor?` – ${money(item.max_verified_price_minor)}`:""}`}</strong><dl><div><dt>Status</dt><dd>{item.status.replaceAll("_"," ")}</dd></div><div><dt>Unit types</dt><dd>{item.available_unit_type_count??"Unknown"}</dd></div><div><dt>Turnover</dt><dd>{item.turnover_summary??(item.target_turnover_at??"Unknown")}</dd></div><div><dt>Last verified</dt><dd>{item.last_verified_at?new Intl.DateTimeFormat("en-PH",{dateStyle:"medium"}).format(new Date(item.last_verified_at)):"Not verified"}</dd></div></dl></div>
        </Link><div className="condo-card-actions"><label><input type="checkbox" checked={selected.includes(item.id)} disabled={!selected.includes(item.id)&&selected.length>=4} onChange={e=>setSelected(old=>e.target.checked?[...old,item.id]:old.filter(id=>id!==item.id))}/> Compare</label><Button type="button" disabled={pending} onClick={()=>void save(item.id)}>Save development</Button></div>
      </article>)}</div>
      {result.data?.pagination.next_cursor&&<Button type="button" onClick={()=>setCursorState({key:filterKey,value:result.data!.pagination.next_cursor!})}>Load more</Button>}
    </div></div>
  </section>;
}

export function CondoComparison() {
  const params=useSearchParams(); const ids=(params.get("ids")??"").split(",").filter(Boolean).slice(0,4);
  const result=useApiData<{data:Development[]}>(ids.length>=2?`/condos/comparison?${ids.map(id=>`ids[]=${encodeURIComponent(id)}`).join("&")}`:null);
  return <section className="condo-comparison"><p className="eyebrow">IESTRA CONDOS</p><h1>Compare developments</h1>{ids.length<2?<p>Select at least two developments from <Link href="/condos">the discovery page</Link>.</p>:!result.ready?<p>Loading comparison…</p>:result.error?<p role="alert">{result.error}</p>:<div className="comparison-grid">{(result.data?.data??[]).map(row=><article key={row.id}><p className="eyebrow">{row.developer}</p><h2><Link href={`/condos/${row.slug}`}>{row.name}</Link></h2><p>{row.city??"Location not specified"}</p><dl><div><dt>Verified price range</dt><dd>{money(row.min_verified_price_minor)}{row.max_verified_price_minor!=null?` – ${money(row.max_verified_price_minor)}`:""}</dd></div><div><dt>Minimum monthly equity</dt><dd>{money(row.min_verified_monthly_equity_minor)}</dd></div><div><dt>Status</dt><dd>{row.status.replaceAll("_"," ")}</dd></div><div><dt>Turnover</dt><dd>{row.turnover_summary??row.target_turnover_at??"Unknown"}</dd></div><div><dt>Latest construction update</dt><dd>{row.latest_verified_construction_at??"Unknown"}</dd></div></dl></article>)}</div>}</section>;
}

type ApiBlock<T>={data:T};
type CondoSection=Record<string,unknown> & {id:string};
export function DevelopmentDetails({slug}:{slug:string}) {
  const project=useApiData<ApiBlock<Development&{description:string|null;official_website:string|null;status_source:string|null;status_source_url:string|null;claimed_tower_count:number|null;verified_tower_count:number|null;claimed_unit_count:number|null;verified_unit_count:number|null;announced_at:string|null;launch_at:string|null;construction_started_at:string|null;actual_turnover_at:string|null}>>(`/condos/${encodeURIComponent(slug)}`);
  const data=useDevelopmentSections(slug);
  const row=project.data?.data;
  return <article className="development-detail">
    {!project.ready?<p>Loading project details…</p>:project.error?<p role="alert">{project.error}</p>:!row?<p>Development not found.</p>:<>
      <p className="eyebrow"><Link href={`/developers/${row.developer_slug}`}>{row.developer}</Link> · IESTRA CONDOS</p><h1>{row.name}</h1><p className="development-location">{[row.city,row.address].filter(Boolean).join(" · ")||"Location not specified"}</p>
      <div className="development-hero">{row.thumbnail_id?<Image src={row.thumbnail_id} alt="" width={1100} height={620} unoptimized/>:<div className="condo-image-empty">Project image unavailable</div>}</div>
      <div className="development-overview"><div><p className="eyebrow">PROJECT STATUS</p><h2>{row.status.replaceAll("_"," ")}</h2><p>Last verified: {row.last_verified_at?new Intl.DateTimeFormat("en-PH",{dateStyle:"medium"}).format(new Date(row.last_verified_at)):"Unknown"}</p></div><div><p className="eyebrow">VERIFIED OFFER RANGE</p><h2>{money(row.min_verified_price_minor)}{row.max_verified_price_minor!=null?` – ${money(row.max_verified_price_minor)}`:""}</h2><p>Available unit types: {row.available_unit_type_count||"Unknown"}</p></div><div><p className="eyebrow">TURNOVER</p><h2>{row.turnover_summary??row.target_turnover_at??"Unknown"}</h2><p>Latest construction update: {row.latest_verified_construction_at??"Unknown"}</p></div></div>
      {row.description&&<section className="development-section"><h2>Developer description</h2><p>{row.description}</p><p className="source-note">Marketing information. Refer to official documents and source links below for verified details.</p></section>}
      <section className="development-section"><h2>Project facts</h2><dl className="development-facts"><div><dt>Towers</dt><dd>{row.verified_tower_count??row.claimed_tower_count??"Unknown"}{row.verified_tower_count===null&&row.claimed_tower_count!==null?" (developer claim)":""}</dd></div><div><dt>Units</dt><dd>{row.verified_unit_count??row.claimed_unit_count??"Unknown"}{row.verified_unit_count===null&&row.claimed_unit_count!==null?" (developer claim)":""}</dd></div><div><dt>Launch</dt><dd>{row.launch_at??"Unknown"}</dd></div><div><dt>Construction started</dt><dd>{row.construction_started_at??"Unknown"}</dd></div><div><dt>Target turnover</dt><dd>{row.target_turnover_at??"Unknown"}</dd></div><div><dt>Actual turnover</dt><dd>{row.actual_turnover_at??"Unknown"}</dd></div></dl></section>
      <section className="development-section"><h2>Amenities</h2><ul className="development-amenities">{(data.amenities.data?.data??[]).map(amenity=><li key={amenity.id}>{String(amenity.name)} · {String(amenity.claim_type)}{amenity.verified_at?" · Verified":" · Source claim"}{amenity.source_url?<> · <a href={String(amenity.source_url)} target="_blank" rel="noreferrer">Source</a></>:null}</li>)}</ul>{data.amenities.ready&&!data.amenities.error&&!data.amenities.data?.data.length&&<p>No amenity information is recorded.</p>}</section>
      <section className="development-section"><h2>Towers and unit types</h2><div className="development-records">{(data.towers.data?.data??[]).map(t=><article key={t.id}><strong>{String(t.name)}</strong><p>Status: {String(t.status).replaceAll("_"," ")}</p><p>Target turnover: {String(t.target_turnover_at??"Unknown")}</p></article>)}{(data["unit-types"].data?.data??[]).map(u=><article key={u.id}><strong>{String(u.name)}</strong><p>{u.bedrooms==null?"Bedroom count unknown":`${String(u.bedrooms)} bedrooms`} · {u.floor_area_sqm==null?"Area unknown":`${String(u.floor_area_sqm)} m²`}</p><p>{String(u.tower??"Tower not specified")}</p></article>)}</div></section>
      <section className="development-section"><h2>Available offers</h2><div className="development-records">{(data.offers.data?.data??[]).map(o=><article key={o.id}><strong>{String(o.title)}</strong><p>{String(o.unit_type)} · {money(o.price_minor==null?null:Number(o.price_minor))}</p><p>Source: <a href={String(o.source_url)} target="_blank" rel="noreferrer">{String(o.source)}</a> · Effective {String(o.effective_at??"Unknown")}</p></article>)}{data.offers.ready&&!data.offers.error&&!data.offers.data?.data.length&&<p>No verified available offers.</p>}</div></section>
      <section className="development-section"><h2>Payment schedules</h2><div className="development-records">{(data.payments.data?.data??[]).map(p=><article key={p.id}><strong>{String(p.unit_type)}</strong><dl><div><dt>Total contract price</dt><dd>{money(p.total_contract_price_minor==null?null:Number(p.total_contract_price_minor))}</dd></div><div><dt>Reservation fee</dt><dd>{money(p.reservation_fee_minor==null?null:Number(p.reservation_fee_minor))}</dd></div><div><dt>Required equity</dt><dd>{money(p.required_equity_minor==null?null:Number(p.required_equity_minor))}</dd></div><div><dt>Equity period</dt><dd>{p.equity_period_months==null?"Unknown":`${String(p.equity_period_months)} months`}</dd></div><div><dt>Monthly equity</dt><dd>{money(p.monthly_equity_minor==null?null:Number(p.monthly_equity_minor))}</dd></div><div><dt>Remaining balance</dt><dd>{money(p.remaining_balance_minor==null?null:Number(p.remaining_balance_minor))}</dd></div></dl><p>Effective {String(p.effective_at)} · <a href={String(p.source_url)} target="_blank" rel="noreferrer">Source terms</a></p></article>)}</div></section>
      <section className="development-section"><h2>Construction timeline</h2><ol className="development-timeline">{(data.timeline.data?.data??[]).map(t=><li key={t.id}><time>{String(t.update_date)}</time><p>{String(t.summary)}</p><p>{t.progress_percent==null?"Progress not disclosed":`${String(t.progress_percent)}%`} · {t.verified_at?"Verified":"Unverified source update"}</p></li>)}</ol></section>
      <section className="development-section"><h2>Project documents</h2><ul>{(data.documents.data?.data??[]).map(doc=><li key={doc.id}><a href={String(doc.document_url)} target="_blank" rel="noreferrer">{String(doc.title)}</a> · {String(doc.document_type).replaceAll("_"," ")} · {String(doc.claim_type)}</li>)}</ul></section>
      <section className="development-section"><h2>Promotions</h2><div className="development-records">{(data.promotions.data?.data??[]).map(p=><article key={p.id}><strong>{String(p.title)}</strong><p>{String(p.details??"Terms not provided")}</p><p>Validity: {String(p.valid_from??"Unknown")} – {String(p.valid_until??"Unknown")} · {p.verified_at?"Verified":"Source claim"}</p><a href={String(p.source_url)} target="_blank" rel="noreferrer">Original source</a></article>)}</div></section>
      <p>Project status source: {row.status_source_url?<a href={row.status_source_url} target="_blank" rel="noreferrer">{row.status_source??"View source"}</a>:"Unknown"}</p><p><Link href={`/condos/compare?ids=${row.id}`}>Add another development to compare</Link>{row.official_website?<> · <a href={row.official_website} target="_blank" rel="noreferrer">Developer website</a></>:null}</p>
    </>}
  </article>;
}

function useDevelopmentSections(slug:string) {
  const path=encodeURIComponent(slug);
  return {
    amenities:useApiData<ApiBlock<CondoSection[]>>(`/condos/${path}/sections/amenities`),
    towers:useApiData<ApiBlock<CondoSection[]>>(`/condos/${path}/sections/towers`),
    "unit-types":useApiData<ApiBlock<CondoSection[]>>(`/condos/${path}/sections/unit-types`),
    offers:useApiData<ApiBlock<CondoSection[]>>(`/condos/${path}/sections/offers`),
    payments:useApiData<ApiBlock<CondoSection[]>>(`/condos/${path}/sections/payments`),
    timeline:useApiData<ApiBlock<CondoSection[]>>(`/condos/${path}/sections/timeline`),
    documents:useApiData<ApiBlock<CondoSection[]>>(`/condos/${path}/sections/documents`),
    promotions:useApiData<ApiBlock<CondoSection[]>>(`/condos/${path}/sections/promotions`),
  };
}

export function SavedDevelopments() {
  const result=useApiData<CursorPage<Development>>("/condos/saved");
  return <section className="account-collection"><p className="eyebrow">YOUR ACCOUNT</p><h1>Saved developments</h1>{result.error&&<p role="alert">{result.error}</p>}<div className="saved-development-list">{(result.data?.data??[]).map(item=><article key={item.id}><Link href={`/condos/${item.slug}`}><strong>{item.name}</strong></Link><span>{item.developer} · {item.city??"Location unknown"}</span><span>{money(item.min_verified_price_minor)}</span></article>)}</div>{result.ready&&!result.error&&!result.data?.data.length&&<p>You have not saved any developments yet.</p>}</section>;
}

export function DeveloperDirectory({slug}:{slug?:string}) {
  const [q,setQ]=useState("");const [debounced,setDebounced]=useState("");
  useEffect(()=>{const t=setTimeout(()=>setDebounced(q),300);return()=>clearTimeout(t);},[q]);
  const detail=useApiData<{data:{developer:{name:string;official_website:string|null;description:string|null};developments:Development[]}}>(slug?`/developers/${encodeURIComponent(slug)}`:null);
  const list=useApiData<CursorPage<{id:string;name:string;slug:string;official_website:string|null;description:string|null}>>(!slug?`/developers${debounced?`?q=${encodeURIComponent(debounced)}`:""}`:null);
  if(slug)return <section className="developer-profile"><p className="eyebrow">IESTRA CONDOS</p>{!detail.ready?<p>Loading developer…</p>:detail.error?<p role="alert">{detail.error}</p>:<><h1>{detail.data?.data.developer.name}</h1>{detail.data?.data.developer.description&&<p>{detail.data.data.developer.description}</p>}{detail.data?.data.developer.official_website&&<p><a href={detail.data.data.developer.official_website} target="_blank" rel="noreferrer">Official website</a></p>}<h2>Developments</h2><div className="developer-project-list">{detail.data?.data.developments.map(project=><article key={project.id}><Link href={`/condos/${project.slug}`}><strong>{project.name}</strong></Link><span>{project.city??"Location unknown"} · {project.status.replaceAll("_"," ")}</span><span>{money(project.min_verified_price_minor)}</span></article>)}</div></>}</section>;
  return <section className="developer-directory"><p className="eyebrow">IESTRA CONDOS</p><h1>Developers</h1><p>Browse developers with published condominium project information.</p><label htmlFor="developer-search">Search developers</label><Input id="developer-search" value={q} onChange={e=>setQ(e.target.value)} maxLength={120} placeholder="Developer name"/>{list.error&&<p role="alert">{list.error}</p>}<div className="developer-project-list">{(list.data?.data??[]).map(developer=><article key={developer.id}><Link href={`/developers/${developer.slug}`}><strong>{developer.name}</strong></Link>{developer.description&&<span>{developer.description}</span>}</article>)}</div>{list.ready&&!list.error&&!list.data?.data.length&&<p>No developers match this search.</p>}</section>;
}
