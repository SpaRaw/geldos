import type { JSX } from "react";

import type { Member } from "@/features/shared-accounts/membersApi";

const selectClass =
  "h-11 rounded-md border border-input bg-transparent px-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none";

interface HolderSelectProps {
  readonly id?: string;
  readonly label?: string;
  readonly value: number | undefined;
  readonly members: readonly Member[];
  readonly disabled?: boolean;
  readonly onChange: (holderId: number) => void;
}

export function HolderSelect({
  id,
  label,
  value,
  members,
  disabled = false,
  onChange,
}: HolderSelectProps): JSX.Element {
  return (
    <select
      id={id}
      aria-label={label}
      className={selectClass}
      value={value ?? ""}
      disabled={disabled}
      onChange={(event) => {
        onChange(Number(event.target.value));
      }}
    >
      {members.map((member) => (
        <option key={member.id} value={member.id} className="bg-card">
          {member.username}
        </option>
      ))}
    </select>
  );
}
