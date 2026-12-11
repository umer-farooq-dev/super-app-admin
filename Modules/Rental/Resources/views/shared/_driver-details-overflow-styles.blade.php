<style>
    .driver-details-summary,
    .driver-details-summary__section,
    .driver-details-summary__content,
    .driver-details-summary__break {
        min-width: 0;
    }

    .driver-details-summary__break {
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .driver-details-summary__name {
        display: -webkit-box;
        overflow: hidden;
        overflow-wrap: anywhere;
        word-break: break-word;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 2;
        line-clamp: 2;
    }

    /* VEN-R29: the contact block holds two short labels; the 110px label column left too little
       room, so phone and email broke mid-text while the other blocks had space to spare. */
    .driver-details-summary__section:first-child .min-w-110px {
        min-width: 3.5rem;
    }

    /* Each block keeps its natural width and moves to the next line when the row is full, so
       text only breaks when a block alone is wider than the card. */
    .driver-details-summary {
        flex-direction: row !important;
        flex-wrap: wrap;
        justify-content: flex-start !important;
        column-gap: 2rem !important;
    }

    .driver-details-summary > .driver-details-summary__section {
        flex: 1 1 auto;
        margin-right: 0 !important;
    }
</style>
