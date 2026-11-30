import Link from "next/link";
export function Pagination({
  previous,
  next,
}: {
  previous?: string;
  next?: string;
}) {
  return (
    <nav className="pagination" aria-label="Results pages">
      {previous && <Link href={previous}>Previous</Link>}
      {next && <Link href={next}>Next</Link>}
    </nav>
  );
}
