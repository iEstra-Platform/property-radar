"use client";
import { useState } from "react";
import { Button, Input } from "../../components/atoms";
import { LocationPicker } from "../property-radar/location-picker";
const modes = [["buy","Buy"],["rent","Rent"],["condos","New developments"],["foreclosed","Foreclosures"]] as const;
export function HomeSearch({ selectedCity = "" }: { selectedCity?: string }) {
 const [location,setLocation]=useState(selectedCity); const [locationText,setLocationText]=useState(""); const [error,setError]=useState("");
 return <form action="/search" className="home-search" role="search" onSubmit={event=>{if(locationText.trim()&&!location){event.preventDefault();setError("Select a matching city or clear the location search.");}else setError("");}}>
  <fieldset className="home-search-modes"><legend className="sr-only">Search category</legend>{modes.map(([value,label],index)=><label key={value}><input type="radio" name="mode" value={value} defaultChecked={index===0}/><span>{label}</span></label>)}</fieldset>
  <div className="home-search-fields"><div className="home-location"><LocationPicker value={location} onChange={setLocation} onQueryChange={setLocationText} cityOnly/><input type="hidden" name="location" value={location}/>{error&&<p role="alert">{error}</p>}</div><div className="search-field"><label htmlFor="home-query">Property or project name</label><Input id="home-query" name="q" type="search" maxLength={120} placeholder="Enter a name"/></div><Button type="submit">Search</Button></div>
 </form>;
}
