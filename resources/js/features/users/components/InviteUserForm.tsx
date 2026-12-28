import { useForm } from '@inertiajs/react';
import { Button, Stack, Typography } from '@mui/material';
import FormField from '../../../components/ui/FormField';
import RoleSelect from './RoleSelect';

export default function InviteUserForm() {
    const form = useForm({ name: '', email: '', role: 'user' });

    return (
        <Stack
            component="form"
            spacing={2}
            sx={{ mb: 3, maxWidth: 480 }}
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/settings/users', { preserveScroll: true, onSuccess: () => form.reset() });
            }}
        >
            <Typography variant="h6" component="h2">
                Pozvat uživatele
            </Typography>
            <FormField form={form} name="name" label="Jméno" required />
            <FormField form={form} name="email" label="E-mail" type="email" required />
            <RoleSelect label="Role" value={form.data.role} onChange={(role) => form.setData('role', role)} />
            <Button type="submit" variant="contained" disabled={form.processing}>
                Poslat pozvánku
            </Button>
        </Stack>
    );
}
