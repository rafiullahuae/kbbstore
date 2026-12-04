{{--
    THE EMIRATE IS ASKED FOR CASH ON DELIVERY ONLY (the owner, 3 Dec 2026):
    "when any paid payment options are selected like stripe, card, tabby tamara or apple pay google pay etc and
     customer press on place order button without selected the emirates, then the emirates (Cities) select field
     should not required ... customer didn't selected the emirates, and the site gave error and forced to select the
     emirates, and the customer left without placing the order." (cart #4409)

    Every Place-order path on this page (checkout.js, stripe-elements, express-wallets, the floating bar) asks the
    browser's own `:invalid`, so the one thing to change is the select's `required`: on for cash on delivery (a courier
    collecting money needs the emirate), off for every paid method. Synced on load, on a payment change, and in the
    capture phase of every click, before any Place-order handler reads the form. No measuring, no request. The server
    takes the same rule (Store\CheckoutController: billing_state required only when payment_method is cod).

    PAID BY CARD: ONLY THE EMAIL (the owner, 4 Dec 2026: "nothing should stop if the payment method is selected except
    COD. the rest of the details can be added later"). The same sync takes `required` off Phone, Name, Building /
    address and City while the card (Stripe) is the chosen method, and puts it back for cash on delivery, Tabby and
    Tamara, whose APIs refuse a session without them. Only boxes rendered as required are touched, so a store whose
    Last name or City is optional stays exactly as it was. Apple Pay / Google Pay do not ask the form at all
    (express-wallets.blade.php). The server takes the same rule ($byCard in Store\CheckoutController::place).
--}}
<script>(function(){var s=document.getElementById('billing_state');var f=['billing_phone','billing_first_name','billing_last_name','billing_address_1','billing_city'].map(function(i){return document.getElementById(i);}).filter(function(e){return e&&e.required;});function sync(){var m=document.querySelector('input[name="payment_method"]:checked');if(s)s.required=!m||m.value==='cod';for(var i=0;i<f.length;i++)f[i].required=!m||m.value!=='stripe';}document.addEventListener('change',function(e){if(e.target&&e.target.name==='payment_method')sync();});document.addEventListener('click',sync,true);sync();})();</script>
