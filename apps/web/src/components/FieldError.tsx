function errorId(fieldId: string): string {
  return `${fieldId}-error`;
}

export function fieldErrorAttributes(fieldId: string, messages?: string[]) {
  return messages?.length ? { 'aria-invalid': true, 'aria-describedby': errorId(fieldId) } : {};
}

export function FieldError({ fieldId, messages, className }: {
  fieldId: string;
  messages?: string[];
  className: string;
}) {
  return messages?.length ? (
    <span id={errorId(fieldId)} className={className} role="alert">{messages[0]}</span>
  ) : null;
}
