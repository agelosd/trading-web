<script setup lang="ts">
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

// The red banner for a page whose data comes from the engine's database, when the database cannot be read.
defineProps<{ error: string }>();
</script>

<template>
    <Alert variant="destructive">
        <AlertTitle>The engine's database cannot be read</AlertTitle>
        <AlertDescription>
            {{ error }}
            <br />
            The dashboard reads it with a login of its own, which may only read
            (TRADE_DB_… in .env). database/create-trade-login.sh creates it.
        </AlertDescription>
    </Alert>
</template>
