import { Link } from '@inertiajs/react';
import { Button, type ButtonProps } from '@mui/material';
import type { ElementType } from 'react';

/** A button that navigates through Inertia without reloading the page. */
export default function LinkButton(props: ButtonProps & { href: string }) {
    // MUI's polymorphic types cannot infer the Inertia link as a root component.
    return <Button {...props} {...{ component: Link as ElementType }} />;
}
