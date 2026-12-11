{{-- The page chrome the Add Store steps share: the page header (Figma 28626:11168), the card
     shell and its two header variants (28626:11393 / 11394, 28626:11192) and the footer buttons
     (28626:11469). Kept in one file so a step cannot drift from the others.

     Tokens: Text/Primary #222324 · Text/Secondary #656566 · Border 1 #E9E9EA · header ink
             #1E2022 / #677788 · Primary #107980 --}}
<style>
        /* Page header — Figma 28626:11168 */
        .biz-page-head { margin-bottom: 16px; }

        .biz-page-head__title {
            display: flex;
            gap: 10px;
            align-items: center;
            margin: 0;
            font-size: 20px;
            font-weight: 600;
            line-height: 24px;
            color: #1E2022;
            text-transform: capitalize;
        }

        .biz-page-head__title img { width: 20px; height: 20px; }

        /* Card — 28626:11393 */
        .biz-card {
            margin-bottom: 1rem;
            padding: 1px;
            background: #fff;
            border: 1px solid rgba(231, 234, 243, 0.5);
            border-radius: 12px;
            filter: drop-shadow(0 6px 6px rgba(140, 152, 164, 0.08));
        }

        /* Card header — 28626:11394 */
        .biz-card__head {
            padding: 16px 21px 17px;
            background: #fff;
            border-bottom: 1px solid rgba(231, 234, 243, 0.7);
            border-radius: 11px 11px 0 0;
        }

        .biz-card__title {
            margin: 0;
            font-size: 18.4px;
            font-weight: 600;
            line-height: 25.73px;
            color: #1E2022;
        }

        .biz-card__subtitle {
            margin: 3px 0 0;
            font-size: 12px;
            font-weight: 400;
            line-height: 19.2px;
            color: #677788;
        }

        /* Basic Information's header is its own variant — Figma 28626:11192: 15/20 padding, a
           solid #E9E9EA rule, an 18px title in Text/Primary and a 12/18 subtitle in Secondary. */
        .biz-card__head--section {
            padding: 15px 20px;
            border-bottom-color: #E9E9EA;
        }

        .biz-card__head--section .biz-card__title {
            font-size: 18px;
            line-height: normal;
            color: #222324;
        }

        .biz-card__head--section .biz-card__subtitle {
            margin-top: 5px;
            line-height: 18px;
            color: #656566;
        }

        /* Body — 28626:11400 / 11401 */
        .biz-card__body {
            padding: 20px;
        }

        /* Footer buttons — Figma 28626:11469 */
        /* The buttons float at the foot of the scroll. Only the group behind them takes a
           surface, and only while it is actually floating -- in its resting place at the end of
           the form it is just two buttons on the page, as before. */
        .biz-actions {
            position: sticky;
            inset-block-end: 0;
            z-index: 3;
            display: flex;
            justify-content: flex-end;
            padding-top: 4px;
            margin-bottom: 1.5rem;
            pointer-events: none;
        }

        .biz-actions__group {
            display: flex;
            gap: 16px;
            padding: 0;
            border: 1px solid transparent;
            border-radius: 12px;
            pointer-events: auto;
            transition: padding .15s ease, background-color .15s ease, box-shadow .15s ease,
                        border-color .15s ease;
        }

        .biz-actions.is-floating .biz-actions__group {
            padding: 10px 12px;
            background: rgba(255, 255, 255, 0.94);
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
            border-color: rgba(231, 234, 243, 0.5);
            box-shadow: 0 6px 20px -6px rgba(51, 66, 87, 0.35);
        }

        /* Zero-height marker that sits where the group rests. */
        .biz-actions__end {
            height: 1px;
            margin-top: -1px;
        }

        .biz-act {
            display: inline-flex;
            gap: 8px;
            align-items: center;
            justify-content: center;
            min-width: 120px;
            height: 40px;
            padding: 0 20px;
            border: 0;
            border-radius: 5px;
            font-size: 14px;
            line-height: 20px;
            text-align: center;
            text-decoration: none;
        }

        .biz-act:hover { text-decoration: none; }

        .biz-act img { width: 14px; height: 14px; }

        .biz-act--secondary {
            font-weight: 400;
            color: #222324;
            background: #E8EAED;
        }

        .biz-act--secondary:hover { color: #222324; }

        .biz-act--primary {
            font-weight: 600;
            color: #FAFBFC;
            background: #107980;
        }

        .biz-act--primary:hover { color: #FAFBFC; }
</style>

<script>
    "use strict";
    // The group only wears its surface while it is floating. The marker after it rests where
    // the group would sit in the flow: while that marker is off screen the group is stuck, and
    // once it scrolls into view the group has reached its place and the surface comes off.
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.biz-actions').forEach(function (bar) {
            var end = bar.nextElementSibling;

            if (! end || ! end.classList.contains('biz-actions__end') || ! window.IntersectionObserver) {
                return;
            }

            new IntersectionObserver(function (entries) {
                bar.classList.toggle('is-floating', ! entries[0].isIntersecting);
            }).observe(end);
        });
    });
</script>
