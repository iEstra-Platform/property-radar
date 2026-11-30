"use client";
import { navigateSession, api, errorMessage } from "@propertyradar/api-client";
import { useState, type ReactNode } from "react";
import Link from "next/link";
import Image from "next/image";
import { usePathname } from "next/navigation";
import logo from "@propertyradar/design-tokens/brand/iestra-logo.png";
import { Alert, AppBar, Box, Drawer, Toolbar, Typography, List, ListItemButton, ListItemText, Button, Accordion, AccordionSummary, AccordionDetails } from "@mui/material";
import { visibleNavigation } from "./navigation";
const width = 264;
export function AdminShell({children,permissions}:{children:ReactNode;permissions:string[]}) {
 const [open,setOpen]=useState(false); const [feedback,setFeedback]=useState(""); const path=usePathname(); const groups=visibleNavigation(permissions);
 const current=groups.flatMap(group=>group.items).find(item=>item.href===path);
 const navigation=<Box component="nav" aria-label="Administration navigation" sx={{px:1,py:2}}>
   <Box sx={{px:2,pb:2}}><Image src={logo} alt="iestra" width={138} height={46} style={{width:138,height:"auto"}}/><Typography variant="caption" color="text.secondary">Console</Typography></Box>
   {groups.map(group=><Accordion key={group.label} disableGutters defaultExpanded={group.items.some(item=>item.href===path)} elevation={0} sx={{"&:before":{display:"none"}}}>
    <AccordionSummary expandIcon={<span aria-hidden="true">⌄</span>} aria-label={group.label}><Typography variant="subtitle2">{group.label}</Typography></AccordionSummary>
    <AccordionDetails sx={{p:0}}><List dense disablePadding>{group.items.map(item=><ListItemButton key={item.href} component={Link} href={item.href} selected={path===item.href} aria-current={path===item.href?"page":undefined} onClick={()=>setOpen(false)}><ListItemText primary={item.label}/></ListItemButton>)}</List></AccordionDetails>
   </Accordion>)}
   <ListItemButton onClick={async()=>{try{await api("/auth/logout",{method:"POST"});navigateSession("/login");}catch(error){setFeedback(errorMessage(error));}}}><ListItemText primary="Sign out"/></ListItemButton>
 </Box>;
 return <Box sx={{display:"flex",minHeight:"100vh"}}><AppBar position="fixed" color="inherit" elevation={0} sx={{borderBottom:1,borderColor:"divider",zIndex:theme=>theme.zIndex.drawer+1}}><Toolbar><Button aria-label="Open navigation" aria-expanded={open} onClick={()=>setOpen(true)} sx={{display:{sm:"none"},mr:2}}>Menu</Button><Typography component="div" variant="h6">iestra Console</Typography><Typography variant="body2" color="text.secondary" sx={{ml:2}}>{current && current.href !== "/" ? `/ ${current.label}` : ""}</Typography></Toolbar></AppBar>
 <Drawer variant="permanent" sx={{display:{xs:"none",sm:"block"},width,flexShrink:0,"& .MuiDrawer-paper":{width,pt:8}}}>{navigation}</Drawer>
 <Drawer open={open} onClose={()=>setOpen(false)} sx={{display:{sm:"none"},"& .MuiDrawer-paper":{width,pt:8}}}>{navigation}</Drawer>
 <Box component="main" id="main" sx={{flex:1,p:{xs:2,md:4},minWidth:0}}><Toolbar/>{feedback&&<Alert severity="error">{feedback}</Alert>}{children}</Box></Box>;
}
