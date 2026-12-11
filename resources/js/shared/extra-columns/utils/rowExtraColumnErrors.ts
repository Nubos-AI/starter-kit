export function rowExtraColumnErrors(
  errors: Partial<Record<string, string>>,
  rowsKey: string,
  index: number,
): Partial<Record<string, string>> {
  const prefix = `${rowsKey}.${index}.`;

  return Object.fromEntries(
    Object.entries(errors)
      .filter(([key]) => key.startsWith(`${prefix}extra_columns.`))
      .map(([key, message]) => [key.slice(prefix.length), message]),
  );
}
