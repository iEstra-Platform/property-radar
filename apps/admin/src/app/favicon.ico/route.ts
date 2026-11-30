import logo from "@propertyradar/design-tokens/brand/iestra-logo.png";

export function GET() {
  return new Response(null, { status: 307, headers: { Location: logo.src } });
}
