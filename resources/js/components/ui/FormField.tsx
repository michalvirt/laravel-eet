import { TextField, type TextFieldProps } from '@mui/material';

type Form<T> = {
    data: T;
    errors: Partial<Record<string, string>>;
    // Inertia types the setter by path; a flat form only needs name and value.
    setData: (name: any, value: any) => void;
};

type Props<T> = Omit<TextFieldProps, 'name' | 'value' | 'onChange' | 'error' | 'form'> & {
    form: Form<T>;
    name: keyof T & string;
};

/** A text field bound to an Inertia form, showing its server error. */
export default function FormField<T>({ form, name, helperText, ...field }: Props<T>) {
    return (
        <TextField
            fullWidth
            {...field}
            name={name}
            value={String(form.data[name] ?? '')}
            onChange={(event) => form.setData(name, event.target.value)}
            error={Boolean(form.errors[name])}
            helperText={form.errors[name] ?? helperText}
        />
    );
}
