import type {
  ButtonHTMLAttributes,
  InputHTMLAttributes,
  SelectHTMLAttributes,
  HTMLAttributes,
  ReactNode,
} from "react";
export function Button({
  className = "",
  ...props
}: ButtonHTMLAttributes<HTMLButtonElement>) {
  return <button className={`button ${className}`} {...props} />;
}
export function Input(props: InputHTMLAttributes<HTMLInputElement>) {
  return <input className="control" {...props} />;
}
export function Select(props: SelectHTMLAttributes<HTMLSelectElement>) {
  return <select className="control" {...props} />;
}
export function Checkbox(
  props: Omit<InputHTMLAttributes<HTMLInputElement>, "type">,
) {
  return <input type="checkbox" {...props} />;
}
export function Badge({ children }: { children: ReactNode }) {
  return <span className="badge">{children}</span>;
}
export function Typography({
  as: Tag = "p",
  ...props
}: HTMLAttributes<HTMLElement> & { as?: "p" | "h1" | "h2" | "h3" }) {
  return <Tag {...props} />;
}
export function Skeleton({ label = "Loading" }: { label?: string }) {
  return (
    <div role="status" aria-label={label} className="skeleton">
      <span className="sr-only">{label}</span>
    </div>
  );
}
